<?php

namespace App\Modules\Chat\Tests\Unit;

use App\Modules\Chat\Services\Parser;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ParserTest extends TestCase
{
    private function read(string $text): array
    {
        return array_map(function (array $entry) {
            $line = [$entry['kind'], $entry['title'], $entry['date']->format('D')];
            foreach (['minutes', 'amount', 'type'] as $field) {
                if ($entry[$field] ?? null) {
                    $line[] = $entry[$field];
                }
            }

            return implode('|', $line);
        }, (new Parser)->parse($text, Carbon::parse('2026-12-27')));
    }

    public static function messages(): array
    {
        return array_map(fn (array $case) => [$case[0], $case[1]], [
            ['Washed the dishes', ['activity|Washed the dishes|Sun']],
            ['worked on Acme payments for 2 hours', ['activity|Worked on Acme payments|Sun|120']],
            ['Spent 1h 30m fixing the Atlas login', ['activity|Fixing the Atlas login|Sun|90']],
            ['Designed posters from 8:30 to 9:55 am', ['activity|Designed posters|Sun|85']],
            ['Met the client 11 to 1pm', ['activity|Met the client|Sun|120']],
            ['Woke up at 6:30 am', ['activity|Woke up at 6:30 am|Sun']],
            ['Yesterday I cleaned the house and cooked dinner', ['activity|Cleaned the house|Sat', 'activity|Cooked dinner|Sat']],
            ['On Friday I visited a friend. Today I rested', ['activity|Visited a friend|Fri', 'activity|Rested|Sun']],
            ['washed and ironed my clothes', ['activity|Washed and ironed my clothes|Sun']],
            ['spent 500 on lunch', ['money|Lunch|Sun|500|expense']],
            ['spent 200 on lunch and 100 on fare', ['money|Lunch|Sun|200|expense', 'money|Fare|Sun|100|expense']],
            ['Bought pineapples for KES 1,250.50', ['money|Pineapples|Sun|1250.50|expense']],
            ['Bought lunch for 500', ['money|Lunch|Sun|500|expense']],
            ['Washed the car and bought soap for 110', ['activity|Washed the car|Sun', 'money|Soap|Sun|110|expense']],
            ['paid 1.5k rent yesterday', ['money|Rent|Sat|1500|expense']],
            ['received 2,000 from a client', ['money|Received from a client|Sun|2000|income']],
            ['moved 500 from Income to Savings', ['money|Moved from Income to Savings|Sun|500|transfer']],
            ['borrowed 3000 from a friend', ['loan|Borrowed from a friend|Sun|3000|expense']],
            ['bought 3 shirts', ['activity|Bought 3 shirts|Sun']],
            ['read The Long Walk for 40 minutes', ['reading|Read The Long Walk|Sun|40']],
            ['Ran 5 km then had a shower', ['activity|Ran 5 km|Sun', 'activity|Had a shower|Sun']],
            ['Finished poster 12, read for half an hour and paid 300 for airtime', ['activity|Finished poster 12|Sun', 'reading|Read|Sun|30', 'money|Airtime|Sun|300|expense']],
            ['journal: a calm day, and I needed it', ['journal|a calm day, and I needed it|Sun']],
            ['add to my journal for Friday: Had a good day.', ['journal|Had a good day.|Fri']],
            ['Journal yesterday - Rested at home', ['journal|Rested at home|Sat']],
            ["Add yesterday's journal: Rested, then cooked", ['journal|Rested, then cooked|Sat']],
            ['journal for 25 December: Celebrated', ['journal|Celebrated|Fri']],
            ['write my journal for Friday', ['journal|Journal for Friday 25 December|Fri']],
            ['add my journal', ['journal|Journal for Sunday 27 December|Sun']],
            ['wrote a journal article', ['activity|Wrote a journal article|Sun']],
            ['Feeling tired but happy', ['journal|Feeling tired but happy|Sun']],
            ['I didn’t exercise', ["missed|I didn't exercise|Sun"]],
            ['I need to buy sheets tomorrow', ['plan|I need to buy sheets tomorrow|Sun']],
            ['what did I do today?', ['question|what did I do today?|Sun']],
            ['hello', ['greeting|hello|Sun']],
            ['been travelling and back at home now', ['activity|Been travelling and back at home now|Sun']],
        ]);
    }

    #[DataProvider('messages')]
    public function test_it_reads_a_message(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->read($text));
    }
}
