<?php

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/** Admin override of an SMS template text (defaults live in config/zaryab-sms.php). */
class NotificationTemplate extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'sms_text', 'updated_by'];
}
