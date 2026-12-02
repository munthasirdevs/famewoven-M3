<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IpRule;
use App\Models\LoginAttempt;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\IpUtils;

class IpSecurityController extends Controller
{
    public function index(Request $request)
    {
        $query = LoginAttempt::query()->with('user:id,name,email')->latest('created_at')->latest('id');

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('portal') && $request->query('portal') !== 'all') {
            $query->where('portal', (string) $request->query('portal'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $escaped = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $pattern = '%'.$escaped.'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("ip_address LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $attempts = $query->paginate(25)->withQueryString();
        $ipRules = IpRule::query()->with('creator:id,name,email')->latest('created_at')->limit(50)->get();

        $since = now()->subDay();
        $suspiciousIps = LoginAttempt::query()
            ->select('ip_address', DB::raw('COUNT(*) as failure_count'), DB::raw('COUNT(DISTINCT email) as distinct_emails'), DB::raw('MAX(created_at) as last_seen_at'))
            ->whereIn('status', [LoginAttempt::STATUS_FAILURE, LoginAttempt::STATUS_BLOCKED])
            ->where('created_at', '>=', $since)
            ->groupBy('ip_address')
            ->orderByDesc('failure_count')
            ->limit(10)
            ->get();

        return view('admin.logs.login-history', [
            'attempts' => $attempts,
            'ipRules' => $ipRules,
            'suspiciousIps' => $suspiciousIps,
            'configuredBlocklist' => (array) config('security.ip_blocklist', []),
            'configuredAdminAllowlist' => (array) config('security.admin_ip_allowlist', []),
        ]);
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'string', 'max:64', function (string $attribute, mixed $value, \Closure $fail): void {
                $candidate = trim((string) $value);
                if (! $this->isValidIpOrCidr($candidate)) {
                    $fail('Enter a valid IPv4/IPv6 address or CIDR range.');
                }
            }],
            'rule_type' => ['required', 'string', Rule::in([IpRule::TYPE_BLOCK, IpRule::TYPE_ALLOW])],
            'scope' => ['required', 'string', Rule::in([IpRule::SCOPE_ALL, IpRule::SCOPE_ADMIN])],
            'reason' => ['nullable', 'string', 'max:255'],
            'expires_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        $ip = trim($validated['ip_address']);
        if ($validated['rule_type'] === IpRule::TYPE_BLOCK && $this->matchesIpOrCidr((string) $request->ip(), $ip)) {
            return back()->withErrors(['ip_address' => 'You cannot add a block rule matching your own current IP address.']);
        }

        $rule = IpRule::query()->create([
            'ip_address' => $ip,
            'rule_type' => $validated['rule_type'],
            'scope' => $validated['rule_type'] === IpRule::TYPE_ALLOW ? IpRule::SCOPE_ADMIN : $validated['scope'],
            'reason' => $validated['reason'] ?? null,
            'expires_at' => isset($validated['expires_hours']) ? now()->addHours((int) $validated['expires_hours']) : null,
            'created_by' => $request->user()->getKey(),
            'created_at' => now(),
        ]);

        ActivityLogger::log(
            'security.ip_rule.created',
            "Created {$rule->rule_type} IP rule for {$rule->ip_address} ({$rule->scope}).",
            ['ip_rule_id' => $rule->id, 'ip_address' => $rule->ip_address, 'rule_type' => $rule->rule_type, 'scope' => $rule->scope],
            $request->user()
        );

        return back()->with('status', "IP {$rule->rule_type} rule saved for {$rule->ip_address}.");
    }

    public function destroyRule(IpRule $ipRule, Request $request): RedirectResponse
    {
        $summary = "{$ipRule->rule_type} {$ipRule->ip_address}";
        $ruleId = $ipRule->id;
        $ipRule->delete();

        ActivityLogger::log(
            'security.ip_rule.deleted',
            "Removed IP security rule ({$summary}).",
            ['ip_rule_id' => $ruleId],
            $request->user()
        );

        return back()->with('status', 'IP rule removed.');
    }

    private function isValidIpOrCidr(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (! str_contains($value, '/')) {
            return false;
        }

        [$ip, $prefix] = explode('/', $value, 2);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || ! ctype_digit($prefix)) {
            return false;
        }

        $bits = (int) $prefix;

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            ? ($bits >= 0 && $bits <= 32)
            : ($bits >= 0 && $bits <= 128);
    }

    private function matchesIpOrCidr(string $ip, string $pattern): bool
    {
        try {
            return IpUtils::checkIp($ip, $pattern);
        } catch (\Throwable) {
            return false;
        }
    }
}
