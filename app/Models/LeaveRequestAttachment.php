<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'path'])]
class LeaveRequestAttachment extends Model
{
    protected $hidden = ['path'];
}
