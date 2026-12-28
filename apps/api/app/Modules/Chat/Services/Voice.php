<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Models\ChatItem;
use App\Modules\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class Voice
{
    public const HOW_LONG = 'How long did it take?';

    private const MOMENTS = [
        'cracked|broke|broken|stolen|stole|crashed|spoilt|fell|leaking' => ['Oh no. I hope it gets sorted soon.'],
        'slept (?:badly|poorly)|tired|exhausted|drained|stressed|overwhelmed|headache|sick|unwell|pain|hurts?|sad|lonely|bad day|rough|depressed|frustrated' => ['That sounds hard. Go easy on yourself today.', 'Sorry to hear that. Take it slowly.'],
        'died|passed away|funeral|burial' => ['I’m so sorry. Take all the time you need.'],
        '(?:power|electricity|lights?|internet|wi-?fi|water|network)\b.*\b(?:back|restored|returned|fixed)' => ['Good, it’s back. Pick up where you left off.'],
        'power|electricity|blackout|outage|internet|wi-?fi|network|no water' => ['That’s annoying. I hope it’s back soon.', 'Not again. I hope it doesn’t take long.'],
        'rain|raining|rained|storm|cold|hot' => ['Stay comfortable out there.'],
        'traffic|jam|stuck|late|delayed' => ['That’s frustrating. I hope it clears up soon.'],
        'home|arrived|reached|landed|travell?ing|travell?ed' => ['Glad you made it. Get some rest if you can.'],
        'slept|nap|napped|rested|relaxed|chilled|sleep|bed' => ['Good. Rest counts too.'],
        'ate|eaten|lunch|breakfast|supper|dinner|tea|coffee|hungry|food' => ['Hope it was a good one.', 'Good, you need the energy.'],
        'happy|great|amazing|won|celebrated|excited|proud|birthday|good day|enjoyed|loved' => ['That’s lovely to hear.', 'That’s great. Enjoy it.'],
        'bored' => ['A quiet moment, then. Want to know what’s left for today? Just ask.'],
    ];

    public function __construct(private readonly WorkAnswers $days) {}

    public function saved(User $user, ChatItem $item, bool $asks): string
    {
        $title = '“'.Str::limit($item->title, 80).'”';
        $minutes = $item->data['minutes'] ?? null;
        $time = $minutes ? ' with '.WorkAnswers::length($minutes) : '';
        if ($item->kind === 'journal') {
            return $this->pick($item->id, ['It’s in your journal.', 'I’ve added that to your journal.']);
        }
        if ($item->kind === 'moved') {
            return "{$item->title}: ".WorkAnswers::names(collect($item->data['tasks'])->pluck('title')).'.';
        }
        if ($item->kind === 'reading') {
            return "Logged your reading of {$title}{$time}.";
        }
        if ($item->data['planned'] ?? false) {
            return "I’ve added {$title} to your tasks".$this->due($item->data['due'] ?? null).'.';
        }
        if (($item->data['after'] ?? null) === 'in_progress') {
            return "Noted on {$title}{$time}. It stays open until you finish it.";
        }
        if (! $item->data['created']) {
            return $this->pick($item->id, ["Nice, {$title} is ticked off{$time}.", "Done: {$title} is ticked off{$time}."]).$this->remaining($user, $item);
        }

        return $this->pick($item->id, ["Nice work. {$title} is saved{$time}.", "Got it, {$title} is saved as done{$time}.", "Well done. I’ve saved {$title}{$time}."])
            .($asks && ! $minutes && ! ($item->data['suggested_time'] ?? null) ? ' '.self::HOW_LONG : '');
    }

    public function moment(User $user, string $text, Carbon $today, int $seed): string
    {
        if (preg_match('/\b(?:woke|woken|awake)\b/i', $text)) {
            $open = $this->days->open($user, $today);

            return $this->hello().(match (true) {
                $open->isEmpty() => ' Nothing is planned for today yet.',
                $open->count() === 1 => " One thing is planned for today: {$open->first()}.",
                default => " {$open->count()} things are planned for today, starting with {$open->first()}.",
            }).$this->days->fromYesterday($user, $today);
        }
        foreach (self::MOMENTS as $words => $replies) {
            if (preg_match('/\b(?:'.$words.')\b/i', $text)) {
                return $this->pick($seed, $replies);
            }
        }

        return $this->pick($seed, ['I hear you. Shall I keep that?', 'I see. Do you want to keep that one?', 'Okay. Should I note that down?']);
    }

    public function doing(int $seed, bool $status = false): string
    {
        return $status
            ? $this->pick($seed, ['Noted. Tell me what you get done and I’ll save it.', 'Okay. When you finish something, tell me and I’ll record it.'])
            : $this->pick($seed, ['Go for it. Tell me when it’s done and I’ll save it.', 'Good luck with it. Tell me when you finish.']);
    }

    public function smallTalk(User $user, string $text, Carbon $today, int $seed): string
    {
        $said = Words::plain($text);
        $name = Str::before(trim($user->name), ' ');

        return match (true) {
            preg_match('/^(?:thanks|thank you|asante|thx)/', $said) === 1 => $this->pick($seed, ['Any time.', 'You’re welcome.']),
            preg_match('/^(?:good ?night|bye|goodbye|see you|later)/', $said) === 1 => $this->goodbye($user, $today),
            preg_match('/^(?:how are you|how is it going|hows it going|whats up|sup$)/', $said) === 1 => 'I’m good, thanks. How’s your day going?',
            preg_match('/^(?:who are you|what can you do|help)/', $said) === 1 => 'I keep track of your days. Tell me what you finished and I’ll save it, or what you spent and I’ll prepare it for you to check. Moments from your day go to your journal. Ask me what’s left, for a report on your week, how long you spent on something, or how your money is doing.',
            preg_match('/^(?:hi|hello|hey|yo|good (?:morning|afternoon|evening)|habari|niaje|sasa|mambo|vipi)/', $said) === 1 => $this->hello($name).' '.$this->pick($seed, ['What have you been up to?', 'How’s your day going?']),
            default => $this->pick($seed, ['Alright.', 'Okay.']),
        };
    }

    private function hello(string $name = ''): string
    {
        $part = match (true) {
            now()->hour < 12 => 'Good morning',
            now()->hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };

        return $name === '' ? "{$part}." : "{$part}, {$name}.";
    }

    private function goodbye(User $user, Carbon $today): string
    {
        $done = $this->days->finished($user, $today, $today)->count();

        return $done ? 'Rest well. You finished '.($done === 1 ? '1 thing' : "{$done} things").' today.' : 'Rest well.';
    }

    private function due(?string $date): string
    {
        return match (true) {
            $date === null => ' without a date',
            Carbon::parse($date)->isToday() => ' for today',
            Carbon::parse($date)->isTomorrow() => ' for tomorrow',
            default => ' for '.Carbon::parse($date)->format('l j F'),
        };
    }

    private function remaining(User $user, ChatItem $item): string
    {
        if (! $item->date->isToday()) {
            return '';
        }
        $left = $this->days->open($user, $item->date)->count();

        return $left ? " {$left} left for today." : ' That was the last one for today.';
    }

    private function pick(int $seed, array $replies): string
    {
        return $replies[$seed % count($replies)];
    }
}
