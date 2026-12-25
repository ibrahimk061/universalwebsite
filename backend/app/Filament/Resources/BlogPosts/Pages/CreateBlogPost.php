<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Services\BlogPostService;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateBlogPost extends CreateRecord
{
    protected static string $resource = BlogPostResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(BlogPostService::class)->create($data);
        } catch (PageRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
    }
}
