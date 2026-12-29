<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;

/** Audit trail append-only. Tidak ada route untuk mengubah/menghapus log. */
class Audit
{
    public static function log(string $category, string $action, string $description, ?Model $subject = null, ?array $changes = null, ?int $userId = null): void
    {
        ActivityLog::create([
            'user_id' => $userId ?? auth()->id(),
            'category' => $category,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'changes' => $changes,
            'ip_address' => app()->runningInConsole() ? 'console' : request()->ip(),
            'created_at' => now(),
        ]);
    }
}
