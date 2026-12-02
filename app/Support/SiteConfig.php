<?php

namespace App\Support;

use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SiteConfig
{
    public static function brandName(): string
    {
        return self::workspaceSetting('brand_name') ?? (string) config('site.brand_name', 'Famewoven');
    }

    public static function contactEmail(): string
    {
        return (string) config('site.contact_email', 'connect@famewoven.com');
    }

    public static function contactPhone(): string
    {
        return (string) config('site.contact_phone', '+1 (307) 445-3324');
    }

    public static function whatsappDigits(): string
    {
        $digits = preg_replace('/\D+/', '', (string) config('site.whatsapp_digits', '13074453324'));

        return $digits !== '' ? $digits : '13074453324';
    }

    public static function responseTimeLabel(): string
    {
        return (string) config('site.response_time_label', '< 4 Hours');
    }

    /**
     * @return list<array{initials: string, name: string, role: string, link_label: string, url: string, bio: string}>
     */
    public static function leadership(): array
    {
        $members = config('site.leadership', []);

        return is_array($members) ? array_values($members) : [];
    }

    private static function workspaceSetting(string $key): ?string
    {
        $request = app()->bound('request') ? request() : null;
        $cacheKey = '_site_config.'.$key;
        if ($request !== null && $request->attributes->has($cacheKey)) {
            $cached = $request->attributes->get($cacheKey);

            return is_string($cached) ? $cached : null;
        }

        try {
            if (! Schema::hasTable('workspace_settings')) {
                $request?->attributes->set($cacheKey, false);

                return null;
            }

            $workspaceId = DB::table('workspaces')->where('slug', Workspace::DEFAULT_SLUG)->value('id');
            if ($workspaceId === null) {
                $request?->attributes->set($cacheKey, false);

                return null;
            }

            $value = DB::table('workspace_settings')
                ->where('workspace_id', $workspaceId)
                ->where('setting_key', $key)
                ->value('value');

            $resolved = is_string($value) && trim($value) !== '' ? trim($value) : null;
            $request?->attributes->set($cacheKey, $resolved ?? false);

            return $resolved;
        } catch (Throwable) {
            return null;
        }
    }
}
