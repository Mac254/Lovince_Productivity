<?php

namespace App\Modules\Tracker\Services;

use App\Modules\Books\Enums\BookKind;
use App\Modules\Books\Models\Book;
use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class Shelf
{
    private const SHORTEST_BOOK_TITLE = 6;

    private function __construct(private readonly Collection $books) {}

    public static function of(User $user): self
    {
        return new self(Book::query()->whereBelongsTo($user)->get());
    }

    public function podcast(?string $channel): ?Book
    {
        $channel = Str::chopEnd(self::plain($channel), ' topic');
        if ($channel === '') {
            return null;
        }

        return $this->only($this->books->filter(fn (Book $book) => $book->kind === BookKind::Podcast
            && in_array($channel, [self::plain($book->title), self::plain($book->author)], true)));
    }

    public function book(string $windowTitle): ?Book
    {
        $window = ' '.self::plain($windowTitle).' ';

        return $this->only($this->books->filter(function (Book $book) use ($window) {
            $title = self::plain($book->title);

            return $book->kind === BookKind::Book
                && strlen($title) >= self::SHORTEST_BOOK_TITLE
                && str_contains($window, " {$title} ");
        }));
    }

    private function only(Collection $matches): ?Book
    {
        return $matches->count() === 1 ? $matches->first() : null;
    }

    private static function plain(?string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $text))));
    }
}
