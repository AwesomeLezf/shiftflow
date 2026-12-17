<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property string $timezone */
#[Fillable(['name', 'timezone'])]
class Location extends Model {}
