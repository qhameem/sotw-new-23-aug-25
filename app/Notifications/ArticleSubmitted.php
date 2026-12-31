<?php

namespace App\Notifications;

use App\Models\Article;
use Illuminate\Notifications\Notification;

class ArticleSubmitted extends Notification
{
    public function __construct(private readonly Article $article) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'message' => "New article submitted by {$this->article->author->name}: {$this->article->title}",
            'link' => route('admin.articles.posts.edit', ['post' => $this->article->id]),
            'article_id' => $this->article->id,
        ];
    }
}
