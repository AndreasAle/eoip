<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationChannel extends Model
{
    protected $table = 'notification_channels';

    protected $guarded = ['id'];

    protected $casts = ['config' => 'array', 'is_configured' => 'boolean', 'is_enabled' => 'boolean'];

}
