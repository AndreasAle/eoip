<?php

namespace App\Support;

use App\Models\AppNotification;
use App\Models\NotificationChannel;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi internal (in-app). Kanal email & WhatsApp berupa adapter yang hanya
 * aktif bila dikonfigurasi di System Settings; saat ini belum dikonfigurasi,
 * sehingga hanya dicatat sebagai "tidak terkirim" di log dan tidak diklaim terkirim.
 */
class Notifier
{
    public static function user(int $userId, string $type, string $severity, string $title, ?string $body = null, ?string $link = null, ?string $dedupe = null): ?AppNotification
    {
        if ($dedupe && AppNotification::where('user_id', $userId)->where('dedupe_key', $dedupe)->exists()) {
            return null;
        }
        $n = AppNotification::create(compact('type', 'severity', 'title', 'body', 'link') + ['user_id' => $userId, 'dedupe_key' => $dedupe]);
        self::externalChannels($n);

        return $n;
    }

    /** Kirim ke pemegang role tertentu yang membawahi toko tsb. @return int jumlah penerima */
    public static function rolesForStore(array $roles, int $storeId, string $type, string $severity, string $title, ?string $body, ?string $link, ?string $dedupe = null): int
    {
        $store = Store::with('area')->find($storeId);
        if (! $store) {
            return 0;
        }
        $users = User::where('is_active', true)->whereIn('role', $roles)->where(function ($q) use ($store) {
            $q->where(fn ($x) => $x->where('role', 'area_manager')->where('area_id', $store->area_id))
                ->orWhere(fn ($x) => $x->where('role', 'regional_manager')->where('region_id', $store->area->region_id))
                ->orWhere(fn ($x) => $x->where('role', 'store_manager')->where('store_id', $store->id))
                ->orWhereNotIn('role', ['area_manager', 'regional_manager', 'store_manager']);
        })->pluck('id');
        $sent = 0;
        foreach ($users as $uid) {
            $sent += self::user($uid, $type, $severity, $title, $body, $link, $dedupe) ? 1 : 0;
        }

        return $sent;
    }

    public static function roles(array $roles, string $type, string $severity, string $title, ?string $body, ?string $link, ?string $dedupe = null): int
    {
        $sent = 0;
        foreach (User::where('is_active', true)->whereIn('role', $roles)->pluck('id') as $uid) {
            $sent += self::user($uid, $type, $severity, $title, $body, $link, $dedupe) ? 1 : 0;
        }

        return $sent;
    }

    private static function externalChannels(AppNotification $n): void
    {
        static $channels;
        $channels ??= NotificationChannel::where('channel', '!=', 'in_app')->get();
        foreach ($channels as $c) {
            if ($c->is_configured && $c->is_enabled) {
                // Titik integrasi: implementasikan pengiriman email/WhatsApp di sini.
                Log::info("[notif:{$c->channel}] adapter siap tetapi belum diimplementasikan untuk notifikasi #{$n->id}");
            }
        }
    }
}
