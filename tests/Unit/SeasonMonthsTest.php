<?php

use App\Support\SeasonMonths;

// Real `season` texts from altaroam.com
it('reads the free-text season into months', function (string $text, array $months) {
    expect(SeasonMonths::months($text))->toBe($months);
})->with([
    'two seasons' => ['Άνοιξη /Φθινό', [2, 3, 4, 8, 9, 10]],
    'range of seasons' => ['Άνοιξη– Φθινόπωρο', range(2, 10)],
    'late spring to autumn' => ['Τέλη άνοιξης έως φθινόπωρο', range(4, 10)],
    'month ranges' => ['Μάρτιος–Ιούνιος /Σεπτέμβριος–Νοέμβριος.', [2, 3, 4, 5, 8, 9, 10]],
    'months with με' => ['Μάιο με Νοέμβριο', range(4, 10)],
    'to start of winter' => ['Άνοιξη έως αρχή χειμώνα', range(2, 11)],
    'all year' => ["'Ολο το χρόνο", range(0, 11)],
    'lowercase no accents' => ['καλοκαιρι', [5, 6, 7]],
    'a date is not a season' => ['11-15/04/26', []],
    'empty' => ['', []],
]);
