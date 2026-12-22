<?php

namespace App\Actions\Docs;

use App\Models\ArticleRecovery;
use RuntimeException;

/** Thrown when a draft was saved from an older version. The text is kept as a recovery copy. */
class StaleDraft extends RuntimeException
{
    public function __construct(public readonly ArticleRecovery $recovery, public readonly int $currentVersion)
    {
        parent::__construct('The draft changed since this editor was opened.');
    }
}
