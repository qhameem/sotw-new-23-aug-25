<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoreJob extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'name', 'definition'];
}
