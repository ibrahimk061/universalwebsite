<?php

namespace App\Domain\Content\Models;

use App\Support\Html\RichText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * FAQ accordion entry on a category or product page.
 *
 * @property int $id
 * @property string $question
 * @property string $answer_html
 * @property int $sort_order
 * @property bool $is_active
 */
class Faq extends Model
{
    protected $fillable = ['question', 'answer_html', 'sort_order', 'is_active'];

    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (Faq $faq) {
            $faq->question = trim(strip_tags($faq->question));
            $faq->answer_html = RichText::clean($faq->answer_html) ?? '';
        });
    }

    public function faqable(): MorphTo
    {
        return $this->morphTo();
    }
}
