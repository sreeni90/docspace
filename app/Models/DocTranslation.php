<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A collection's or category's name (and a collection's description) in another language. */
class DocTranslation extends Model
{
    protected $fillable = ['title', 'description'];
}
