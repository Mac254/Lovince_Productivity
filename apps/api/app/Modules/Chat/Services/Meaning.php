<?php

namespace App\Modules\Chat\Services;

final class Meaning
{
    private const DID = 'read|wrote|written|rewrote|made|built|rebuilt|bought|ran|sent|learnt|swept|paid|did|done|took|taken|gave|given|taught|drove|drew|drawn|cut|began|sold|withdrew|met|went|had|put|set|led|held|kept|shot|found|fed|hung|laid|rode|swam|brought|caught|chose|chosen|spoke|spent|(?!need|bleed|exceed|proceed|indeed|hundred|speed|seed|weed)[a-z]{2,}ed';

    private const MOODS = 'tired|bored|excited|stressed|exhausted|worried|annoyed|scared|confused|disappointed|blessed|interested|pleased|married|embarrassed|frustrated|motivated|relieved|surprised|shocked|depressed|overwhelmed|drained|delighted|thrilled';

    private const MEETING = 'meeting|meet|call|interview|session|class|lesson|workout|stand-?up|review|exam|demo|sync';

    private const LIVED = 'woke|woken|slept|overslept|napped|rested|relaxed|chilled|dreamt|dreamed|got|gotten|arrived|reached|came|left|been|stayed|returned|landed|travell?ed|commuted|ate|eaten|drank|showered|bathed|enjoyed|loved|liked|hated|missed|wanted|needed|wished|hoped|laughed|cried|smiled|survived|happened|died|rained|lost|forgot|forgotten|remembered|noticed|reali[sz]ed|thought|believed|decided|heard|seemed|waited|celebrated|gone|won|watched|partied|played'
        .'|looked (?!at\b|into\b|for\b|through\b|after\b|up\b)[a-z]+|turned \d+|started (?:raining|to rain|feeling)|learn(?:t|ed)\b.*\b(?:a ?lot|so much)\b|prepared (?:my ?self|for (?:work|school|the day))|got ready|freshened up|spent time with|family time|binged|talked to (?:my|mum|mom|dad)|chatted with'
        .'|went (?:home|back|out|off|for an? (?:walk|run|jog|swim|drive)|to (?:bed|sleep|work|town|school|church|the office|look for|see|visit)\b)'
        .'|had (?!(?:[\w\'-]+ ){0,5}(?:'.self::MEETING.')\b)[a-z]+'
        .'|took (?:an? |the |my )?(?:[a-z]+ )?(?:nap|break|rest|shower|bath|bus|matatu|taxi)';

    private const ROUTINE = 'woke|woken|got up|got out of bed|slept|overslept|went to (?:bed|sleep)|napped|rested|took (?:an? |the |my )?(?:[a-z]+ )?(?:nap|shower|bath|break|rest)|had (?:an? |my )?(?:shower|bath|nap|breakfast|lunch|dinner|supper|tea|meal|snack)|showered|bathed|freshened up|got ready|prepared (?:my ?self|for (?:work|school|the day))|ate|cooked|watched|played|binged|chilled|relaxed|went (?:home|out|back|for an? (?:walk|run|jog|swim|drive)|to (?:town|church|the gym|the market|the shop|the office|work|school|visit|see|look for))|came (?:home|back)|got home|spent time with|family time|celebrated|partied|travell?ed|commuted|visited';

    private const LIVED_NOUNS = 'nap|sleep|rest|break|outage|blackout|traffic|commute|power|electricity|internet|rain|sleeping|resting|waiting|raining|feeling';

    private const HAPPENED = 'is|was|were|are|got|went|came|has|lost|gone|off|out|left|took|kept';

    public static function isWork(string $text, ?int $minutes): bool
    {
        $text = self::bare($text);

        return match (true) {
            self::isLived($text), self::starts($text, self::MOODS) => false,
            self::starts($text, self::DID.'|managed to|done with') => true,
            preg_match('/^(?!.*\b(?:is|was|are|were|isn\'t|not|nearly|almost)\b).+\s(?:done|finished|completed|sorted)$/i', $text) === 1 => true,
            $minutes === null, preg_match('/\b(?:'.self::LIVED_NOUNS.')\b/i', $text) === 1 => false,
            default => preg_match('/\b(?:'.self::HAPPENED.')\b/i', $text) !== 1,
        };
    }

    public static function isHappening(string $text): bool
    {
        $text = self::bare($text);

        return self::isLived($text) || self::starts($text, self::MOODS.'|hungry|thirsty|sleepy|sick|unwell|happy|sad|lonely|angry|bored|cold|proud|ill|broke|late|stuck')
            || preg_match('/\b(?:power|electricity|lights?|internet|wi-?fi|water|network|traffic|rain|weather)\b.*\b(?:lost|gone|off|out|back|restored|returned|down|slow|bad|heavy|started|stopped)\b|^(?:it|it\'s|its|it is|it was)\s.*\brain/i', $text) === 1;
    }

    public static function isSpoken(string $text): bool
    {
        return preg_match('/^(?:i|we|he|she|they|it|you|what a|my|our|there|this|that)\b/i', trim($text)) === 1;
    }

    public static function isRoutine(string $text): bool
    {
        return self::starts(self::bare($text), self::ROUTINE);
    }

    public static function isLived(string $text): bool
    {
        return self::starts(self::bare($text), self::LIVED);
    }

    private static function starts(string $text, string $words): bool
    {
        return preg_match('/^(?:'.$words.')\b/i', $text) === 1;
    }

    private static function bare(string $text): string
    {
        return (string) preg_replace(['/^[\w .\/&-]{2,40}:\s+/', '/^(?:finally|already|quickly|even|actually|basically|kindly)\s+/i'], '', trim($text));
    }
}
