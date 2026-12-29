<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'region_id', 'area_id', 'store_id', 'is_active', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function region() { return $this->belongsTo(Region::class); }

    public function area() { return $this->belongsTo(Area::class); }

    public function store() { return $this->belongsTo(Store::class); }

    public function notificationsInbox() { return $this->hasMany(AppNotification::class); }

    public function hasPermission(string $permission): bool
    {
        $perms = config('eoip.roles.'.$this->role.'.permissions', []);

        if (in_array('*', $perms, true) || in_array($permission, $perms, true)) {
            return true;
        }
        foreach ($perms as $p) {
            if (str_ends_with($p, '.*') && str_starts_with($permission, substr($p, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    public function roleLabel(): string
    {
        return config('eoip.roles.'.$this->role.'.label', $this->role);
    }

    public function scopeLabel(): string
    {
        return match (config('eoip.roles.'.$this->role.'.scope')) {
            'region' => 'Regional '.($this->region?->name ?? '-'),
            'area' => 'Area '.($this->area?->name ?? '-'),
            'store' => 'Toko '.($this->store?->name ?? '-'),
            default => 'Seluruh perusahaan',
        };
    }
}
