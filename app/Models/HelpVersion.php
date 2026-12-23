<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An earlier product version whose guides stay readable ("2.x"). The current version has no row. */
class HelpVersion extends Model
{
    protected $fillable = ['slug', 'label', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function editions(): HasMany
    {
        return $this->hasMany(ArticleEdition::class, 'version_id');
    }
}
