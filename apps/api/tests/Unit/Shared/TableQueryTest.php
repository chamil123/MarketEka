<?php

declare(strict_types=1);

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Http\Request;

function tableQuery(string $query, string $defaultDirection = 'asc'): TableQuery
{
    return TableQuery::fromRequest(Request::create('/staff/accounts?'.$query), ['name', 'email'], ['status', 'role'], 'name', $defaultDirection);
}

it('keeps only the sorts, filters and page sizes a screen allows', function (): void {
    $query = tableQuery('search=+nimal+&filter[status]=active&filter[password]=x&filter[role]=&sort=email&direction=desc&page=3&per_page=50');

    expect($query->toArray())->toBe([
        'search' => 'nimal',
        'filters' => ['status' => 'active'],
        'sort' => 'email',
        'direction' => 'desc',
        'per_page' => 50,
    ])->and($query->page)->toBe(3);

    expect(tableQuery('sort=password&direction=sideways&per_page=1000&page=-4')->toArray())->toBe([
        'search' => '',
        'filters' => [],
        'sort' => 'name',
        'direction' => 'asc',
        'per_page' => 25,
    ])->and(tableQuery('page=-4')->page)->toBe(1);
});

it('sorts a newly chosen column ascending unless told otherwise', function (): void {
    expect(tableQuery('sort=email', 'desc')->direction)->toBe('asc')
        ->and(tableQuery('', 'desc')->direction)->toBe('desc')
        ->and(tableQuery('filter[status][]=active')->filters)->toBe([]);
});

it('counts pages', function (): void {
    expect((new TableResult([], 0, 1, 25))->lastPage())->toBe(1)
        ->and((new TableResult([], 51, 1, 25))->toArray())->toBe(['rows' => [], 'total' => 51, 'page' => 1, 'per_page' => 25, 'last_page' => 3])
        ->and((new TableResult([1, 2], 2, 1, 25))->map(fn (int $n): int => $n * 10)->rows)->toBe([10, 20]);
});
