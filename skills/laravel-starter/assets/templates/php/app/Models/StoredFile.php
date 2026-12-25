<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int|string $id
 * @property int|string $user_id
 * @property string $key
 * @property string $name
 * @property int $bytes
 */
#[Fillable(['user_id', 'name', 'bytes', 'key'])]
#[Hidden(['key', 'user_id'])]
class StoredFile extends Model {}
