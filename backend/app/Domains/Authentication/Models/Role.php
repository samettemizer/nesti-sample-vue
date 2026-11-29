<?php

namespace App\Domains\Authentication\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const NAMES = ['Admin', 'AssistantAdmin', 'Auditor', 'Treasurer'];
    protected $table = 'Roles';
    protected $primaryKey = 'Id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
}
