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
            ['i got up at 6:45 sswept the yard cleaned myu room and now i am at my desk', ['moment|Got up at 6:45|Sun', 'activity|Swept the yard|Sun', 'activity|Cleaned my room|Sun', 'doing|now i am at my desk|Sun']],
            ['worked on the Atlas site cleaned the house', ['activity|Worked on the Atlas site|Sun', 'activity|Cleaned the house|Sun']],
            ['woke up tired', ['moment|Woke up tired|Sun']],
            ['I read a book called Atomic Habits', ['reading|Read a book called Atomic Habits|Sun']],
            ['worked on Acme payments for 2 hours', ['activity|Worked on Acme payments|Sun|120']],
            ['Spent 1h 30m fixing the Atlas login', ['activity|Fixing the Atlas login|Sun|90']],
            ['Designed posters from 8:30 to 9:55 am', ['activity|Designed posters|Sun|85']],
            ['Met the client 11 to 1pm', ['activity|Met the client|Sun|120']],
            ['Woke up at 6:30 am', ['moment|Woke up at 6:30 am|Sun']],
            ['Yesterday I cleaned the house and cooked dinner', ['activity|Cleaned the house|Sat', 'activity|Cooked dinner|Sat']],
            ['On Friday I visited a friend. Today I rested', ['activity|Visited a friend|Fri', 'moment|Rested|Sun']],
            ['washed and ironed my clothes', ['activity|Washed and ironed my clothes|Sun']],
            ['spent 500 on lunch', ['money|Lunch|Sun|500|expense']],
            ['spent 200 on lunch and 100 on fare', ['money|Lunch|Sun|200|expense', 'money|Fare|Sun|100|expense']],
            ['Bought pineapples for KES 1,250.50', ['money|Pineapples|Sun|1250.50|expense']],
            ['Bought lunch for 500', ['money|Lunch|Sun|500|expense']],
            ['Washed the car and bought soap for 110', ['activity|Washed the car|Sun', 'money|Soap|Sun|110|expense']],
            ['paid 1.5k rent yesterday', ['money|Rent|Sat|1500|expense']],
            ['received 2,000 from a client', ['money|Received from a client|Sun|2000|income']],
            ['moved 500 from Income to Savings', ['money|Moved from Income to Savings|Sun|500|transfer']],
            ['borrowed 3000 from Sam', ['money|Borrowed from Sam|Sun|3000|transfer']],
            ['paid sam back 500', ['money|Paid sam back|Sun|500|transfer']],
            ['Sam paid me back 500', ['money|Sam paid me back|Sun|500|transfer']],
            ['Sam sent me 500', ['money|Sam sent me|Sun|500|income']],
            ['bought airtime 50 and lunch 200', ['money|Airtime|Sun|50|expense', 'money|Lunch|Sun|200|expense']],
            ['spent 200 yesterday on fare and 50 on water', ['money|Fare|Sat|200|expense', 'money|Water|Sat|50|expense']],
            ['bought bread and milk for 120', ['money|Bread and milk|Sun|120|expense']],
            ['fare 100 bob', ['money|Fare|Sun|100|expense']],
            ['paid rent 12k from M-Pesa', ['money|Rent from M-Pesa|Sun|12000|expense']],
            ['deposited 1000 to Savings', ['money|Deposited to Savings|Sun|1000|transfer']],
            ['spent 13 on a charge for the KES 1,000 sent to Sam', ['money|13 on a charge for the KES 1,000 sent to Sam|Sun|expense']],
            ['spent 7 on a send money charge', ['money|A send money charge|Sun|7|expense']],
            ['got 35,000 for salary', ['money|Salary|Sun|35000|income']],
            ['Finished posters 12–19', ['activity|Finished posters 12–19|Sun']],
            ['got home at 8', ['moment|Got home at 8|Sun']],
            ['sent 3 invoices', ['activity|Sent 3 invoices|Sun']],
            ['bought soap for 100, sent the invoices', ['money|Soap|Sun|100|expense', 'activity|Sent the invoices|Sun']],
            ['paid 600 for gas, paid to Sam', ['money|Gas, paid to Sam|Sun|600|expense']],
            ['Finished poster 12', ['activity|Finished poster 12|Sun']],
            ['bought 3 shirts', ['activity|Bought 3 shirts|Sun']],
            ['read The Long Walk for 40 minutes', ['reading|Read The Long Walk|Sun|40']],
            ['Ran 5 km then had a shower', ['activity|Ran 5 km|Sun', 'moment|Had a shower|Sun']],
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
            ['I need to buy sheets tomorrow', ['plan|Buy sheets|Sun']],
            ['what did I do today?', ['question|what did I do today?|Sun']],
            ['hello', ['greeting|hello|Sun']],
            ['hey washed the car', ['moment|Hey washed the car|Sun']],
            ['good morning, washed the car', ['activity|Washed the car|Sun']],
            ['i have woken up', ['moment|Woken up|Sun']],
            ['and electricity got lost', ['moment|Electricity got lost|Sun']],
            ['the client approved the designs', ['moment|The client approved the designs|Sun']],
            ['laundry done', ['activity|Laundry done|Sun']],
            ['had a meeting with the team', ['activity|Had a meeting with the team|Sun']],
            ['had lunch with a friend', ['moment|Had lunch with a friend|Sun']],
            ["i'm working on the Atlas site", ["doing|i'm working on the Atlas site|Sun"]],
            ['remind me to call Sam on friday', ['plan|Call Sam|Sun']],
            ['it will rain tomorrow', ['moment|It will rain tomorrow|Sun']],
            ['been travelling and back at home now', ['moment|Been travelling and back at home now|Sun']],
            ['fare 80', ['money|Fare|Sun|80|expense']],
            ['90 fare back', ['money|Fare back|Sun|90|expense']],
            ['airtime 120 and tokens 160', ['money|Airtime|Sun|120|expense', 'money|Tokens|Sun|160|expense']],
            ['lunch was 330 also airtime 100', ['money|Lunch|Sun|330|expense', 'money|Airtime|Sun|100|expense']],
            ['was doing orbit from 8:50 upto 11:10', ['activity|Was doing orbit|Sun|140']],
            ['worked on atlas from 10:15am to 1:35', ['activity|Worked on atlas|Sun|200']],
            ['summit poster from 2 25 pm - 19:00', ['activity|Summit poster|Sun|275']],
            ['was doing comet from 16:55 upto 7:50 pm', ['activity|Was doing comet|Sun|175']],
            ['slept at 12:30am woke at 10am', ['moment|Slept at 12:30am|Sun', 'moment|Woke at 10am|Sun']],
            ['at 19:50 i made supper', ['activity|Made supper|Sun']],
            ['just now washed clothes', ['activity|Washed clothes|Sun']],
            ['watched a movie', ['moment|Watched a movie|Sun']],
            ['went for a walk', ['moment|Went for a walk|Sun']],
            ['i learned alot today', ['moment|Learned alot|Sun']],
            ['spent time with family from 7:50 pm to 9:35 pm', ['moment|Spent time with family|Sun|105']],
            ['family time 7:25 - 9 55 pm', ['moment|Family time|Sun|150']],
            ['prepared my self and went to look for a gift', ['moment|Prepared my self|Sun', 'moment|Went to look for a gift|Sun']],
        ]);
    }

    #[DataProvider('messages')]
    public function test_it_reads_a_message(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->read($text));
    }

    public function test_it_reads_the_time_of_day(): void
    {
        $starts = fn (string $text) => array_column((new Parser)->parse($text, Carbon::parse('2026-12-27')), 'start');

        $this->assertSame([450], $starts('woke up at 7:30'));
        $this->assertSame([60], $starts('slept at 1 am'));
        $this->assertSame([900], $starts('met the client at 3'));
        $this->assertSame([1200], $starts('cooked dinner at 8'));
        $this->assertSame([870], $starts('designed posters from 2:30 to 4'));
        $this->assertSame([1020, null], $starts('went to the shop at 5 and bought milk'));
        $this->assertSame([null], $starts('sold 3 chairs at 200'));
    }
}
