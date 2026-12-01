<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitorTraffic extends Model
{
    use HasFactory;

    private const ANALYTICS_SESSION_PREFIX = 'ats_';

    public const DEVICE_TYPES = ['desktop', 'mobile', 'tablet', 'unknown'];

    public const CLASS_HUMAN = 'human';

    public const CLASS_KNOWN_BOT = 'known_bot';

    public const CLASS_UNCERTAIN = 'uncertain';

    public const CLASS_INTERNAL = 'internal';

    public const CLASSIFICATIONS = [
        self::CLASS_HUMAN,
        self::CLASS_KNOWN_BOT,
        self::CLASS_UNCERTAIN,
        self::CLASS_INTERNAL,
    ];

    public const BROWSER_FAMILIES = [
        'google chrome' => 'Google Chrome',
        'mozilla firefox' => 'Mozilla Firefox',
        'apple safari' => 'Apple Safari',
        'microsoft edge' => 'Microsoft Edge',
        'opera' => 'Opera',
        'internet explorer' => 'Internet Explorer',
        'other' => 'Other',
        'unknown' => 'Unknown',
    ];

    public const OS_FAMILIES = [
        'windows' => 'Windows',
        'windows 10/11' => 'Windows',
        'windows 8.1' => 'Windows',
        'windows 7' => 'Windows',
        'macos' => 'macOS',
        'ios' => 'iOS',
        'android' => 'Android',
        'linux' => 'Linux',
        'chrome os' => 'Chrome OS',
        'other' => 'Other',
        'unknown' => 'Unknown',
    ];

    protected $table = 'visitor_traffic';

    protected $fillable = [
        'event_id',
        'event_type',
        'occurred_at',
        'received_at',
        'source_category',
        'consent_mode',
        'consent_version',
        'site_id',
        'visitor_id',
        'session_id',
        'user_id',
        'method',
        'path',
        'url',
        'referer',
        'referer_domain',
        'ip_address',
        'user_agent',
        'device_type',
        'browser',
        'os',
        'country',
        'status_code',
        'is_bot',
        'traffic_classification',
        'is_conversion',
    ];

    protected $hidden = ['user_agent', 'user_id', 'country'];

    protected $casts = [
        'status_code' => 'integer',
        'is_bot' => 'boolean',
        'is_conversion' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected function sessionId(): Attribute
    {
        return Attribute::get(static function (?string $value): ?string {
            if ($value !== null && preg_match('/\Aats_[a-f0-9]{60}\z/', $value) === 1) {
                return $value;
            }

            return self::analyticsSessionToken($value);
        });
    }

    protected function url(): Attribute
    {
        return Attribute::get(self::targetUrl(...));
    }

    protected function referer(): Attribute
    {
        return Attribute::get(self::referrerOrigin(...));
    }

    protected function ipAddress(): Attribute
    {
        return Attribute::get(self::anonymizeIp(...));
    }

    protected function deviceType(): Attribute
    {
        return Attribute::get(static function (?string $value): string {
            $type = self::labelKey($value);

            return in_array($type, self::DEVICE_TYPES, true) ? $type : 'unknown';
        });
    }

    protected function browser(): Attribute
    {
        return Attribute::get(static fn (?string $value): string => self::BROWSER_FAMILIES[self::labelKey($value)] ?? 'Unknown');
    }

    protected function os(): Attribute
    {
        return Attribute::get(static fn (?string $value): string => self::OS_FAMILIES[self::labelKey($value)] ?? 'Unknown');
    }

    public static function analyticsSessionToken(?string $sessionId): ?string
    {
        $key = config('app.key');
        if ($sessionId === null || $sessionId === '' || ! is_string($key) || trim($key) === '') {
            return null;
        }

        $site = config('app.url');
        $siteUrl = is_string($site) ? self::targetUrl($site) : null;
        if ($siteUrl === null) {
            return null;
        }

        $scope = rtrim($siteUrl, '/');
        $digest = hash_hmac('sha256', "visitor-traffic:session\0{$scope}\0{$sessionId}", $key);

        return self::ANALYTICS_SESSION_PREFIX.substr($digest, 0, 60);
    }

    public static function targetUrl(?string $url): ?string
    {
        return self::sanitizeHttpUrl($url, includePath: true);
    }

    public static function referrerOrigin(?string $url): ?string
    {
        return self::sanitizeHttpUrl($url, includePath: false);
    }

    private static function sanitizeHttpUrl(?string $url, bool $includePath): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $isIpv6 = str_starts_with($host, '[') && str_ends_with($host, ']')
            && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (! in_array($scheme, ['http', 'https'], true)
            || (! $isIpv6 && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false)) {
            return null;
        }

        $port = $parts['port'] ?? null;
        $origin = $scheme.'://'.$host;
        if ($port !== null && $port !== ($scheme === 'https' ? 443 : 80)) {
            $origin .= ':'.$port;
        }

        return $includePath ? $origin.($parts['path'] ?? '/') : $origin;
    }

    /**
     * User relationship (if authenticated)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Query Scopes
     */
    public function scopeHumans($query)
    {
        return $query->where('is_bot', false)
            ->where('traffic_classification', '!=', self::CLASS_INTERNAL);
    }

    public function scopeBots($query)
    {
        return $query->where('is_bot', true);
    }

    public function scopeKnownBots($query)
    {
        return $query->where('traffic_classification', self::CLASS_KNOWN_BOT);
    }

    public function scopeUncertain($query)
    {
        return $query->where('traffic_classification', self::CLASS_UNCERTAIN);
    }

    public function scopeInternal($query)
    {
        return $query->where('traffic_classification', self::CLASS_INTERNAL);
    }

    public function scopeVerifiedHumans($query)
    {
        return $query->where('is_bot', false)->where('traffic_classification', self::CLASS_HUMAN);
    }

    public static function classifyTraffic(?string $userAgent, bool $isInternal = false): string
    {
        if ($isInternal) {
            return self::CLASS_INTERNAL;
        }

        if (self::isBotUserAgent($userAgent)) {
            return self::CLASS_KNOWN_BOT;
        }

        if ($userAgent === null || trim($userAgent) === '' || preg_match('/\b(curl|wget|python-requests|go-http-client|headless|phantom|playwright|puppeteer|libwww|postmanruntime)\b/i', $userAgent) === 1) {
            return self::CLASS_UNCERTAIN;
        }

        return self::CLASS_HUMAN;
    }

    public function scopePeriod($query, string $period = '30d')
    {
        return match ($period) {
            'today' => $query->whereDate('created_at', today()),
            '24h' => $query->where('created_at', '>=', now()->subHours(24)),
            '7d' => $query->where('created_at', '>=', now()->subDays(7)),
            '30d' => $query->where('created_at', '>=', now()->subDays(30)),
            '90d' => $query->where('created_at', '>=', now()->subDays(90)),
            'all' => $query,
            default => $query->where('created_at', '>=', now()->subDays(30)),
        };
    }

    /** Project addresses to an IPv4 /24 or IPv6 /48 display value. */
    public static function anonymizeIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }
        if (preg_match('/\A((?:[0-9]{1,3}\.){3})xxx\z/i', $ip, $matches) === 1) {
            $prefix = $matches[1];

            return filter_var($prefix.'0', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $prefix.'xxx' : null;
        }

        $packed = filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : false;
        if ($packed === false) {
            return self::legacyIpv6Mask($ip);
        }
        if (strlen($packed) === 4 || self::isMappedIpv4($packed)) {
            return implode('.', unpack('C3', substr($packed, -4))).'.xxx';
        }

        return self::maskIpv6Prefix($packed);
    }

    private static function legacyIpv6Mask(string $ip): ?string
    {
        if (preg_match('/\A[0-9a-f:]+:(xxxx(?::xxxx){0,4})\z/i', $ip, $matches) !== 1) {
            return null;
        }

        $address = str_ireplace('xxxx', '0', $ip);
        if (! str_contains($address, '::')) {
            $segments = explode(':', $address);
            if (count($segments) - count(explode(':', $matches[1])) < 3 || count($segments) > 8) {
                return null;
            }
            $address = implode(':', array_pad($segments, 8, '0'));
        }

        $packed = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? inet_pton($address) : false;

        // Older mapped masks did not preserve the underlying IPv4 prefix.
        return $packed !== false && ! self::isMappedIpv4($packed) ? self::maskIpv6Prefix($packed) : null;
    }

    private static function isMappedIpv4(string $packed): bool
    {
        return str_starts_with($packed, str_repeat("\0", 10)."\xff\xff");
    }

    private static function maskIpv6Prefix(string $packed): string
    {
        return implode(':', array_map(dechex(...), unpack('n3', $packed))).':xxxx:xxxx:xxxx:xxxx:xxxx';
    }

    public static function analyticsDeviceType(?string $userAgent): string
    {
        $type = self::detectDeviceType($userAgent);
        if ($type === 'mobile' || $type === 'tablet') {
            return $type;
        }

        return $type === 'desktop' && in_array(self::analyticsOs($userAgent), ['Windows', 'macOS', 'Linux', 'Chrome OS'], true)
            && ! in_array(self::analyticsBrowser($userAgent), ['Unknown', 'Other'], true) ? 'desktop' : 'unknown';
    }

    public static function analyticsBrowser(?string $userAgent): string
    {
        return self::BROWSER_FAMILIES[self::labelKey(self::detectBrowser($userAgent))] ?? 'Unknown';
    }

    public static function analyticsOs(?string $userAgent): string
    {
        return self::OS_FAMILIES[self::labelKey(self::detectOs($userAgent))] ?? 'Unknown';
    }

    private static function labelKey(?string $value): string
    {
        return strtolower(trim($value ?? '', ' '));
    }

    /**
     * Detect device type safely without heavy external libraries.
     */
    public static function detectDeviceType(?string $userAgent): string
    {
        if (empty($userAgent)) {
            return 'desktop';
        }

        $ua = strtolower($userAgent);

        if (self::isBotUserAgent($ua)) {
            return 'bot';
        }

        if (str_contains($ua, 'ipad') || str_contains($ua, 'tablet') || str_contains($ua, 'playbook') || str_contains($ua, 'silk')) {
            return 'tablet';
        }

        if (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone') || str_contains($ua, 'ipod') || str_contains($ua, 'blackberry') || str_contains($ua, 'windows phone')) {
            return 'mobile';
        }

        return 'desktop';
    }

    /**
     * Detect if user agent belongs to a known crawler/bot.
     */
    public static function isBotUserAgent(?string $userAgent): bool
    {
        if (empty($userAgent)) {
            return false;
        }

        $ua = strtolower($userAgent);
        $botSignatures = [
            'bot', 'crawl', 'spider', 'slurp', 'googlebot', 'bingbot', 'yandex',
            'duckduckbot', 'baiduspider', 'facebookexternalhit', 'facebot',
            'twitterbot', 'rogerbot', 'linkedinbot', 'embedly', 'quora link preview',
            'showyoubot', 'outbrain', 'pinterest', 'slackbot', 'vkshare', 'w3c_validator',
            'semrush', 'ahrefs', 'mj12bot', 'petalbot', 'bytespider', 'dotbot', 'zoominfobot'
        ];

        foreach ($botSignatures as $sig) {
            if (str_contains($ua, $sig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detect Browser Name from User Agent.
     */
    public static function detectBrowser(?string $userAgent): string
    {
        if (empty($userAgent)) {
            return 'Unknown';
        }

        $ua = $userAgent;

        if (self::isBotUserAgent($ua)) {
            return 'Crawler / Bot';
        }

        if (preg_match('/Edg(?:e)?\/([0-9.]+)/i', $ua)) {
            return 'Microsoft Edge';
        }

        if (preg_match('/OPR\/([0-9.]+)/i', $ua) || preg_match('/Opera\/([0-9.]+)/i', $ua)) {
            return 'Opera';
        }

        if (preg_match('/Chrome\/([0-9.]+)/i', $ua) && !preg_match('/Edg/i', $ua)) {
            return 'Google Chrome';
        }

        if (preg_match('/Firefox\/([0-9.]+)/i', $ua)) {
            return 'Mozilla Firefox';
        }

        if (preg_match('/Safari\/([0-9.]+)/i', $ua) && !preg_match('/Chrome/i', $ua)) {
            return 'Apple Safari';
        }

        if (preg_match('/MSIE|Trident/i', $ua)) {
            return 'Internet Explorer';
        }

        return 'Other';
    }

    /**
     * Detect Operating System from User Agent.
     */
    public static function detectOs(?string $userAgent): string
    {
        if (empty($userAgent)) {
            return 'Unknown';
        }

        $ua = $userAgent;

        if (preg_match('/Windows NT 10/i', $ua)) {
            return 'Windows 10/11';
        }
        if (preg_match('/Windows NT 6.3/i', $ua)) {
            return 'Windows 8.1';
        }
        if (preg_match('/Windows NT 6.1/i', $ua)) {
            return 'Windows 7';
        }
        if (preg_match('/Windows/i', $ua)) {
            return 'Windows';
        }
        if (preg_match('/iPhone|iPad|iPod/i', $ua)) {
            return 'iOS';
        }
        if (preg_match('/Mac OS X|Macintosh/i', $ua)) {
            return 'macOS';
        }
        if (preg_match('/Android/i', $ua)) {
            return 'Android';
        }
        if (preg_match('/Linux/i', $ua)) {
            return 'Linux';
        }
        if (preg_match('/CrOS/i', $ua)) {
            return 'Chrome OS';
        }

        return 'Other';
    }

    /**
     * Extract human-readable referer domain.
     */
    public static function extractRefererDomain(?string $referer, ?string $currentHost = null): string
    {
        if (empty($referer)) {
            return 'Direct / None';
        }

        $parsed = parse_url($referer);
        if (empty($parsed['host'])) {
            return 'Direct / None';
        }

        $host = strtolower($parsed['host']);
        $host = preg_replace('/^www\./', '', $host);

        if ($currentHost && (str_contains($host, $currentHost) || str_contains($currentHost, $host))) {
            return 'Internal Navigation';
        }

        // Common social/search shortcuts for cleaner analytics
        if (str_contains($host, 'google.')) return 'Google Search';
        if (str_contains($host, 'bing.')) return 'Bing Search';
        if (str_contains($host, 'duckduckgo.')) return 'DuckDuckGo';
        if (str_contains($host, 't.co') || str_contains($host, 'x.com') || str_contains($host, 'twitter.com')) return 'X / Twitter';
        if (str_contains($host, 'linkedin.com') || str_contains($host, 'lnkd.in')) return 'LinkedIn';
        if (str_contains($host, 'instagram.com')) return 'Instagram';
        if (str_contains($host, 'youtube.com')) return 'YouTube';
        if (str_contains($host, 'facebook.com')) return 'Facebook';
        if (str_contains($host, 'reddit.com')) return 'Reddit';
        if (str_contains($host, 'github.com')) return 'GitHub';

        return $host;
    }
}

