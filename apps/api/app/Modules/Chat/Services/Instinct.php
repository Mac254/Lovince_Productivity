<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Models\ChatItem;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;

final class Instinct
{
    private const CONFIDENCE = 0.8;

    private const WORK = 'work';

    private const LIFE = 'life';

    private const CHOICE_WEIGHT = 5;

    private const EVERYDAY = [
        'my brother came over', 'my sister visited us', 'mum called me', 'dad is coming', 'my friend is getting married', 'a friend passed by',
        'it rained all day', 'the weather is cold', 'it is hot outside', 'the sun is out', 'the lights went off', 'electricity is gone',
        'power is back', 'the internet is down', 'no water in the house', 'the road was muddy', 'the matatu took long', 'traffic was bad',
        'the bus was full', 'my phone died', 'the phone fell', 'the battery is low', 'neighbours were loud', 'the dog barked all night',
        'the baby cried', 'the food was good', 'lunch was nice', 'tea was cold', 'the match was good', 'our team lost', 'arsenal won',
        'the movie was boring', 'the song is nice', 'church was good', 'the party was fun', 'the wedding was beautiful', 'the day was long',
        'the morning was slow', 'the night was short', 'the week is almost over', 'the weekend is here', 'a long day', 'a quiet evening',
        'my head hurts', 'my back is sore', 'the doctor was kind', 'the shop was closed', 'prices are high', 'the city is busy',
        'the house is quiet', 'everyone is asleep', 'the kids are playing', 'someone stole my shoes', 'the car broke down', 'the client is happy',
        'the boss was angry', 'people are kind', 'the office was empty', 'a stranger helped me', 'sam called about something', 'the queue was long',
        'christmas is near', 'new year is coming', 'life is good', 'things are hard', 'nothing much', 'just chilling', 'the news is bad',
    ];

    public function __construct(private readonly Examples $examples = new Examples) {}

    public function looksLikeWork(User $user, string $text): bool
    {
        $choices = $this->choices($user);
        $same = $choices->last(fn (array $choice) => Words::key($choice[0]) === Words::key($text));
        if ($same) {
            return $same[1] === self::WORK;
        }

        $learner = new Learner([
            ...Task::query()->whereBelongsTo($user)->where('status', TaskStatus::Completed)->distinct()->pluck('title')
                ->map(fn (string $title) => [$title, Meaning::isLived($title) ? self::LIFE : self::WORK]),
            ...array_map(fn (string $text) => [$text, self::LIFE], self::EVERYDAY),
            ...$this->examples->workLife(),
            ...$choices->flatMap(fn (array $choice) => array_fill(0, self::CHOICE_WEIGHT, $choice)),
        ], everyWord: true, evenly: true);

        return $learner->guess($text, self::CONFIDENCE) === self::WORK;
    }

    private function choices(User $user): Collection
    {
        return ChatItem::query()->whereBelongsTo($user)
            ->whereNotNull('data->kept_as')->orderBy('id')->get()
            ->map(fn (ChatItem $item) => [$item->data['text'] ?? $item->title, $item->data['kept_as'] === 'task' ? self::WORK : self::LIFE]);
    }
}
