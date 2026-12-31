<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->writeLog('laravel.log', $this->sampleLog());
});

it('shows the grouped view and links each group to its entries', function () {
    $response = $this->get('/logs?view=groups')
        ->assertOk()
        ->assertSee('different messages', false)
        ->assertSee('Payment service down')
        ->assertSee('group=', false);

    preg_match('/group=([a-f0-9]{12})/', $response->getContent(), $m);

    $this->get('/logs?group=' . $m[1])
        ->assertOk()
        ->assertSee('Back to groups')
        ->assertSee('Showing', false);
});

it('draws the timeline with a link for each bar', function () {
    $this->get('/logs')
        ->assertOk()
        ->assertSee('Entries per 6 hours')
        ->assertSee('from=2026-02-22T00%3A00', false);
});

it('turns an old ?date= link into a from / to range', function () {
    $this->get('/logs?date=2026-02-23')
        ->assertOk()
        ->assertSee('value="2026-02-23T00:00"', false)
        ->assertSee('value="2026-02-23T23:59"', false)
        ->assertSee('Payment service down')
        ->assertDontSee('App started');
});

it('highlights search words', function () {
    $this->get('/logs?search=payment')
        ->assertOk()
        ->assertSee('<mark>Payment</mark> service down', false);
});

it('explains how to search in a pop-up, and keeps a pattern search on', function () {
    $this->get('/logs')
        ->assertOk()
        ->assertSee('data-open-search-help', false)
        ->assertSee('id="ll-search-help"', false)
        ->assertSee('Has all of these words')
        ->assertSee('<code>card declined</code> finds these words side by side', false)
        ->assertSee('name="regex" value=""', false)
        ->assertDontSee('loglens::ui.');

    $this->get('/logs?regex=1&search=' . urlencode('payment|redeclare'))
        ->assertOk()
        ->assertSee('name="regex" value="1"', false)
        ->assertSee('Pattern search is on')
        ->assertSee('Payment');
});

it('shows the picked times on the buttons that open the calendar', function () {
    $this->get('/logs?from=2026-02-22&to=' . urlencode('2026-02-23T11:30'))
        ->assertOk()
        ->assertSee('id="ll-calendar"', false)
        ->assertSee('<span>22 Feb 2026, 00:00</span>', false)
        ->assertSee('<span>23 Feb 2026, 11:30</span>', false)
        ->assertDontSee('Any time</span>', false);

    $this->get('/logs?from=nonsense')->assertOk()->assertSee('<span>Any time</span>', false);
});

it('warns about a broken search pattern', function () {
    $this->get('/logs?search=' . urlencode('payment (') . '&regex=1')
        ->assertOk()
        ->assertSee('This pattern is not valid');
});

it('sends new entries for Live mode', function () {
    $size = filesize(storage_path('logs/laravel.log'));
    File::append(storage_path('logs/laravel.log'), "[2026-02-24 08:00:00] local.ERROR: Fresh problem\n");

    $this->getJson('/logs/tail?file=laravel.log&after=' . $size)
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('reset', false)
        ->assertJson(fn ($json) => $json->where('html', fn ($html) => str_contains($html, 'Fresh problem'))->etc());

    $this->getJson('/logs/tail?file=laravel.log&after=99999999')->assertJsonPath('reset', true);
    $this->getJson('/logs/tail?file=../x.log&after=0')->assertNotFound();
});

it('downloads only the entries that match the filters', function () {
    $response = $this->get('/logs/download/laravel.log?level=critical');

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('laravel-filtered.log')
        ->and($response->streamedContent())->toBe("[2026-02-23T13:30:45.123456+00:00] production.CRITICAL: Payment service down\n");

    // No filters: the whole file, as in 1.0.
    expect(file_get_contents($this->get('/logs/download/laravel.log')->baseResponse->getFile()->getPathname()))
        ->toBe($this->sampleLog());
});

it('deletes a file when allowed', function () {
    $this->writeLog('old.log', "[2026-01-01 00:00:00] local.INFO: x\n");

    $this->post('/logs/delete/old.log')->assertRedirect()->assertSessionHas('success');
    expect(File::exists(storage_path('logs/old.log')))->toBeFalse();

    $this->post('/logs/delete/missing.log')->assertSessionHas('error');
});

it('follows allow_clear for deleting unless allow_delete is set', function () {
    config(['loglens.allow_clear' => false]);
    $this->post('/logs/delete/laravel.log')->assertForbidden();

    config(['loglens.allow_clear' => true, 'loglens.allow_delete' => false]);
    $this->post('/logs/delete/laravel.log')->assertForbidden();
    $this->get('/logs')->assertDontSee('Delete file');

    expect(File::exists(storage_path('logs/laravel.log')))->toBeTrue();
});

it('shows stack trace steps and editor links in the entry panel', function () {
    config(['loglens.editor' => 'vscode']);
    $log = "[2026-02-22 11:07:15] local.ERROR: Boom {\"exception\":\"[object] (RuntimeException(code: 0): Boom at /var/www/app/Jobs/Sync.php:44)\n"
        . "[stacktrace]\n#0 /var/www/app/Jobs/Sync.php(44): App\\\\Jobs\\\\Sync->handle()\n"
        . "#1 /var/www/vendor/laravel/framework/src/Container.php(36): Illuminate\\\\Container->call()\n"
        . "#2 /var/www/vendor/laravel/framework/src/Pipeline.php(12): Illuminate\\\\Pipeline->run()\n#3 {main}\n\"} \n";
    $this->writeLog('laravel.log', $log);

    $html = $this->getJson('/logs/entry?file=laravel.log&offset=0')->assertOk()->json('html');

    expect($html)->toContain('4 steps, 1 in your code')
        ->and($html)->toContain('vscode://file//var/www/app/Jobs/Sync.php:44')
        ->and($html)->toContain('steps in vendor packages')
        ->and($html)->toContain('App\Jobs\Sync-&gt;handle()');
});

it('maps editor paths from a container to your machine', function () {
    config([
        'loglens.editor' => 'phpstorm',
        'loglens.editor_remote_path' => '/var/www',
        'loglens.editor_local_path' => '/Users/me/My App',
    ]);

    expect(\Laxmidhar\LogLens\Support\Editor::url('/var/www/app/A.php', 3))
        ->toBe('phpstorm://open?file=/Users/me/My%20App/app/A.php&line=3')
        ->and(\Laxmidhar\LogLens\Support\Editor::url('/var/www/app/A.php', null))->toContain('line=1');

    config(['loglens.editor' => null]);
    expect(\Laxmidhar\LogLens\Support\Editor::url('/var/www/app/A.php', 3))->toBeNull();
});

it('hides Live on later pages and when turned off', function () {
    $this->get('/logs')->assertSee('data-live', false);
    $this->get('/logs?view=groups')->assertDontSee('data-live ', false);

    config(['loglens.live_interval' => 0]);
    $this->get('/logs')->assertDontSee('data-live ', false);
});

it('puts details and the first steps of app code under each row, for Full mode', function () {
    $this->writeLog('laravel.log', implode("\n", [
        '[2026-03-01 10:00:00] local.ERROR: Card declined {"order":1001,"exception":"[object] (RuntimeException(code: 0): Card declined at /var/www/app/Pay.php:31)',
        '[stacktrace]',
        '#0 /var/www/vendor/laravel/framework/src/Pipeline.php(10): Illuminate\\Pipeline\\Pipeline->then()',
        '#1 /var/www/app/Http/Controllers/OrderController.php(22): App\\Pay->charge()',
        '#2 {main}',
        '"}',
        '[2026-03-01 10:00:01] local.WARNING: Slow order {"order":1001}',
        '[2026-03-01 10:00:02] local.INFO: Plain line',
        '',
    ]));

    $html = $this->get('/logs')
        ->assertOk()
        ->assertSee('data-rows-set="full"', false)
        ->assertSee('ll-entry-preview', false)
        ->assertSee('&quot;order&quot;: 1001', false)
        ->getContent();

    preg_match_all('/<span class="ll-entry-preview-frame">(.*?)<\/span>/s', $html, $frames);
    expect($frames[1])->toHaveCount(1)
        ->and($frames[1][0])->toContain('OrderController.php:22')
        ->and(implode('', $frames[1]))->not->toContain('Pipeline.php');

    // The plain line has nothing more to show, so it gets no preview.
    expect(substr_count($html, 'class="ll-entry-preview"'))->toBe(2);

    // The switch only belongs to the list, not the grouped view.
    $this->get('/logs?view=groups')->assertDontSee('data-rows-set', false);
});

it('lets people pick how many entries each page shows', function () {
    $lines = [];
    for ($i = 1; $i <= 60; $i++) {
        $lines[] = sprintf('[2026-03-01 10:%02d:00] local.INFO: Entry %d', $i % 60, $i);
    }
    $this->writeLog('laravel.log', implode("\n", $lines) . "\n");

    // Default: the max_entries setting, which is not written in links.
    $this->get('/logs')
        ->assertOk()
        ->assertSee('<option value="" selected>500</option>', false)
        ->assertDontSee('per_page=', false);

    $page = $this->get('/logs?per_page=25&page=2')->assertOk();
    $page->assertSee('<option value="25" selected>25</option>', false)
        ->assertSee('Entry 35')
        ->assertDontSee('Entry 36<')
        ->assertSee('page=3&amp;per_page=25', false);
    expect(substr_count($page->getContent(), 'class="ll-entry '))->toBe(25);

    // Values that are not in the list fall back to the setting.
    expect(substr_count($this->get('/logs?per_page=7')->getContent(), 'class="ll-entry '))->toBe(60);

    // The max_entries setting is always one of the choices.
    config(['loglens.max_entries' => 40]);
    $this->get('/logs')->assertSee('<option value="" selected>40</option>', false)
        ->assertSee('value="25"', false);
});

it('marks download links so the page loader skips them', function () {
    $this->get('/logs')
        ->assertSee('data-loading', false)
        ->assertSee('/logs/download/laravel.log" data-no-loader', false);
});

it('keeps Live inside the open group', function () {
    $path = storage_path('logs/laravel.log');
    preg_match('/group=([a-f0-9]{12})/', $this->get('/logs?view=groups&level=critical')->getContent(), $m);
    $this->get('/logs?group=' . $m[1])->assertSee('"group":"' . $m[1] . '"', false);

    $size = filesize($path);
    File::append($path, "[2026-02-24 08:00:00] production.CRITICAL: Payment service down\n[2026-02-24 08:00:01] local.ERROR: Something else\n");

    $tail = $this->getJson('/logs/tail?file=laravel.log&after=' . $size . '&group=' . $m[1])->assertJsonPath('count', 1);
    expect($tail->json('html'))->toContain('Payment service down')->toContain('group=' . $m[1])->not->toContain('Something else');
});

it('tells the page when Live could not send every new entry', function () {
    $path = storage_path('logs/laravel.log');
    $size = filesize($path);
    $line = "[2026-02-24 08:00:00] local.INFO: Busy\n";

    File::append($path, str_repeat($line, 200));
    $this->getJson('/logs/tail?file=laravel.log&after=' . $size)->assertJsonPath('skipped', false);

    File::append($path, $line);
    $this->getJson('/logs/tail?file=laravel.log&after=' . $size)->assertJsonPath('skipped', true)->assertJsonPath('count', 201);
});

it('has a copy button for each part of an entry that is there', function () {
    $offsetOf = fn (string $word) => strrpos(substr($this->sampleLog(), 0, strpos($this->sampleLog(), $word)), '[');

    $plain = $this->getJson('/logs/entry?file=laravel.log&offset=0')->json('html');
    expect($plain)->toContain('data-copy-part="text"')->not->toContain('data-copy-part="extra"')->not->toContain('data-copy-part="trace"');

    $details = $this->getJson('/logs/entry?file=laravel.log&offset=' . $offsetOf('local.WARNING'))->json('html');
    expect($details)->toContain('data-copy-part="extra"');

    $trace = $this->getJson('/logs/entry?file=laravel.log&offset=' . $offsetOf('local.ERROR'))->json('html');
    expect($trace)->toContain('data-copy-part="trace"');
});

it('links to the last hour, today and the last 7 days', function () {
    $this->travelTo('2026-02-23 14:00:30');

    $this->get('/logs?level=critical')
        ->assertSee('level=critical&amp;from=2026-02-23T13%3A00', false)
        ->assertSee('level=critical&amp;from=2026-02-23T00%3A00', false)
        ->assertSee('level=critical&amp;from=2026-02-16T14%3A00', false);

    $this->get('/logs?from=2026-02-23T13:00')
        ->assertSee('Payment service down')
        ->assertDontSee('Query ran');
});

it('shows several levels at once, and turns each one on and off', function () {
    $this->get('/logs?level=critical,error')
        ->assertOk()
        ->assertSee('Payment service down')
        ->assertSee('Cannot redeclare')
        ->assertDontSee('App started')
        ->assertSee('Critical, Error')
        // Clicking Error takes it out, clicking Info adds it.
        ->assertSee('/logs?file=laravel.log&amp;level=critical"', false)
        ->assertSee('level=critical%2Cerror%2Cinfo"', false)
        ->assertSee('"level":"critical,error"', false);

    // Taking out the last one shows everything again.
    $this->get('/logs?level=error')->assertSee('class="ll-chip ll-chip-error" href="' . route('loglens.index', ['file' => 'laravel.log']) . '"', false);
    $this->get('/logs?level=error,all')->assertSee('App started');
    $this->get('/logs?level=nonsense')->assertOk()->assertSee('Nothing matches these filters');
    $this->get('/logs?level[]=error')->assertOk();
});

it('hides entries like one you pick, everywhere the filters work', function () {
    $path = storage_path('logs/laravel.log');
    $html = $this->getJson('/logs/entry?file=laravel.log&offset=0')->json('html');
    preg_match('/data-field="group">([a-f0-9]{12})</', $html, $m);

    $this->get('/logs?hide=' . $m[1])
        ->assertDontSee('App started')
        ->assertSee('Payment service down')
        ->assertSee('1 message hidden')
        ->assertDontSee('Showing only')
        ->assertSee('Download these results')
        ->assertSee('name="hide" value="' . $m[1] . '"', false);
    $this->get('/logs?view=groups&hide=' . $m[1])->assertDontSee('App started');
    $this->get('/logs?hide=nonsense')->assertSee('App started')->assertDontSee('message hidden');

    expect($this->get('/logs/download/laravel.log?hide=' . $m[1])->streamedContent())->not->toContain('App started');
    $this->getJson('/logs/api/entries?hide=' . $m[1])->assertJsonPath('meta.total', 4);

    $size = filesize($path);
    File::append($path, "[2026-02-24 08:00:00] local.INFO: App started\n[2026-02-24 08:00:01] local.INFO: Something new\n");
    $this->getJson('/logs/tail?file=laravel.log&hide=' . $m[1] . '&after=' . $size)->assertJsonPath('count', 1);
});
