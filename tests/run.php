<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
require '/tmp/bx-assert.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Helpers\ExtensionHelper;
use App\Models\{Cart, Category, Currency, Extension, Order, Product, Role, Service, User, UserSession};
use Illuminate\Support\Facades\{Auth, Cache, DB, Event, Mail, RateLimiter, Schema};
use Illuminate\Support\{Once, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentStock\{Places, Rules};
use Paymenter\Extensions\Others\BloxentStock\Admin\Resources\PoolResource\Pages\ManagePools;
use Paymenter\Extensions\Others\BloxentStock\Admin\Resources\RuleResource\Pages\ManageRules;
use Paymenter\Extensions\Others\BloxentStock\Admin\Resources\WaitResource\Pages\ManageWaits;
use Paymenter\Extensions\Others\BloxentStock\Livewire\{Line, Mine};
use Paymenter\Extensions\Others\BloxentStock\Models\{Part, Pool, Rule, Wait};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what\n       want ".json_encode($want, 320)."\n       got  ".Str::limit(json_encode($got, 320), 500)."\n";
}
function has(string $what, string $needle, string $in, bool $want = true): void { is($what, $want, str_contains(html_entity_decode($in, ENT_QUOTES), $needle)); }

if (! Schema::hasTable('ext_bloxent_stock_waits')) { echo "Turn the extension on first.\n"; exit(1); }
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
// What waits for the end of a request runs once, not again with every next one.
$end = fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app());
Event::listen(Illuminate\Foundation\Events\Terminating::class, $end);
try {
    Mail::fake(); Cache::setDefaultDriver('array'); config(['cache.limiter' => 'array', 'settings.tos' => null, 'settings.mail_must_verify' => false, 'settings.tax_enabled' => false]);
    foreach ([Wait::class, Part::class, Pool::class, Rule::class] as $one) { $one::query()->delete(); }
    if (Schema::hasTable('ext_bloxent_regions_papers')) { DB::table('ext_bloxent_regions_papers')->delete(); } // comes back at the end
    $code = Currency::first()->code; config(['settings.default_currency' => $code]);
    $cat = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]);
    $product = fn (string $name, ?int $stock, ?Category $in = null) => tap(Product::create(['name' => $name, 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => ($in ?? $cat)->id, 'stock' => $stock]), function ($p) use ($code) { $plan = $p->plans()->create(['name' => 'm', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']); $plan->prices()->create(['currency_code' => $code, 'price' => 5, 'setup_fee' => 0]); });
    $person = fn (?int $role = null, int $days = 100) => tap(User::withoutEvents(fn () => User::create(['first_name' => 'Anna', 'last_name' => 'Lang', 'email' => strtolower(Str::random(12)).'@example.com', 'password' => 'x', 'role_id' => $role])), fn ($u) => DB::table('users')->where('id', $u->id)->update(['created_at' => now()->subDays($days)]) && class_exists(Paymenter\Extensions\Others\BloxentRegions\Regions::class) && Paymenter\Extensions\Others\BloxentRegions\Regions::live($u, 'AT'))->fresh(); // Regions may stand in the shop and asks for a country
    $stock = fn (Product $p) => ($n = DB::table('products')->where('id', $p->id)->value('stock')) === null ? null : (int) $n;
    $service = function (User $u, Product $p, string $status = 'active', int $many = 1, $ends = null) use ($code) { $o = Order::create(['user_id' => $u->id, 'currency_code' => $code]); return $o->services()->create(['user_id' => $u->id, 'product_id' => $p->id, 'plan_id' => $p->plans()->first()->id, 'price' => 5, 'quantity' => $many, 'currency_code' => $code, 'status' => $status, 'expires_at' => $ends ?? now()->addMonth()]); };
    // Orders a cart the way a person does. Says what they were told, or nothing.
    $buy = function (User $u, array $items) use ($code) {
        $c = Cart::create(['user_id' => $u->id, 'currency_code' => $code])->fresh();
        $r = Illuminate\Http\Request::create('/cart', 'GET', [], ['cart' => $c->ulid]); $r->setLaravelSession(app('session.store')); app()->instance('request', $r); Illuminate\Support\Facades\Facade::clearResolvedInstance('request'); Once::flush(); Auth::login($u);
        foreach ($items as [$p, $n]) { $c->items()->create(['product_id' => $p->id, 'plan_id' => $p->plans()->first()->id, 'quantity' => $n, 'config_options' => [], 'checkout_config' => []]); } Once::flush();
        $before = Order::where('user_id', $u->id)->count(); $page = Livewire::withCookies(['cart' => $c->ulid])->test(App\Livewire\Cart::class)->call('checkout');
        $told = collect($page->effects['dispatches'] ?? [])->map(fn ($d) => json_encode($d, 320))->implode(' '); Once::flush();
        Auth::logout(); $done = Order::where('user_id', $u->id)->count() > $before; $c->items()->delete(); $c->delete();
        return $done ? null : ($told ?: 'no order, nothing said');
    };
    $state = fn (Wait $w) => $w->fresh()->state;
    $a = $person(); $b = $person(); $c = $person(); $d = $person();

    // The line.
    $p = $product('Oak', 0); Auth::login($a); $w1 = Places::line($a, $p); $w2 = Places::line($b, $p); $w3 = Places::line($c, $p);
    is('once in line', $w1->id, Places::line($a, $p)->id); is('numbers', [1, 2, 3], [Places::number($w1), Places::number($w2), Places::number($w3)]); is('nothing free, nothing given', 0, Places::give($p->id));
    Mail::fake(); DB::table('notifications')->delete(); $p->fresh()->update(['stock' => 1]);
    is('a place goes to the first', ['free', 'waits', 'waits'], [$state($w1), $state($w2), $state($w3)]); is('and out of the stock', 0, $stock($p)); is('for 24 hours', true, $w1->fresh()->until->between(now()->addHours(24)->subMinute(), now()->addHours(24)->addMinute()));
    is('told', 1, DB::table('notifications')->where('user_id', $a->id)->count()); is('only the first', 0, DB::table('notifications')->where('user_id', $b->id)->count());
    is('the others move up', [1, 2], [Places::number($w2), Places::number($w3)]);
    Auth::login($a); is('sees one', 1, Product::find($p->id)->stock); is('not as a change', false, Product::find($p->id)->isDirty()); Auth::login($b); is('others none', 0, Product::find($p->id)->stock); Auth::logout(); is('a guest none', 0, Product::find($p->id)->stock);
    has('others cannot order it', 'Oak', (string) $buy($d, [[$p, 1]])); is('still kept', 0, $stock($p));
    has('two are too many', 'Oak', (string) $buy($a, [[$p, 2]])); is('still kept for them', 'free', $state($w1)); is('and no place lost', 0, $stock($p));
    is('the one it is kept for can', null, $buy($a, [[$p, 1]])); is('bought', 'bought', $state($w1)); is('count is right', 0, $stock($p)); Auth::login($a); is('no more after', 0, Product::find($p->id)->stock);

    // Nobody came.
    $p->fresh()->increment('stock'); is('next one', 'free', $state($w2)); DB::table('ext_bloxent_stock_waits')->where('id', $w2->id)->update(['until' => now()->subMinute()]); Auth::login($b); request()->attributes->remove('bxstock.mine'); is('too late sees none', 0, Product::find($p->id)->stock); is('too late', 1, Places::late()); is('goes on', ['missed', 'free'], [$state($w2), $state($w3)]); is('nothing lost, nothing made', 0, $stock($p));
    Places::back($w3->fresh(), 'left'); is('given back', 'left', $state($w3)); is('free for all', 1, $stock($p)); Places::back($w3->fresh(), 'left'); is('only once', 1, $stock($p)); is('late has nothing', 0, Places::late());
    is('anybody buys it', null, $buy($d, [[$p, 1]])); is('gone', 0, $stock($p));
    $w = Places::line($a, $p); $p->fresh()->update(['stock' => null]); is('no end of it: may order', 'free', $state($w)); is('stays without a number', null, $stock($p)); Places::back($w->fresh(), 'left'); is('also after', null, $stock($p));
    $q = $product('Three', 0); $ws = collect([$a, $b, $c])->map(fn ($u) => Places::line($u, $q)); $q->fresh()->update(['stock' => 5]); is('several at once', ['free', 'free', 'free'], $ws->map($state)->all()); is('the rest for all', 2, $stock($q));
    $r = $product('Rolled', 0); $w = Places::line($a, $r); try { DB::transaction(function () use ($r) { $r->fresh()->increment('stock'); throw new RuntimeException('x'); }); } catch (RuntimeException) {} is('an order that failed wakes nobody', 'waits', $state($w)); is('nothing free', 0, $stock($r));

    // When.
    $s = $product('Soon', 0); is('nobody knows', null, Places::soon($s->id, 1)); $x = $service($d, $s, 'active', 1, now()->addDays(9)); $y = $service($d, $s, 'active', 1, now()->addDays(4)); is('they stay', null, Places::soon($s->id, 1));
    foreach ([$x, $y] as $one) { App\Models\ServiceCancellation::withoutEvents(fn () => $one->cancellation()->create(['type' => 'end_of_period', 'reason' => ''])); }
    is('first', now()->addDays(4)->toDateString(), Places::soon($s->id, 1)?->toDateString()); is('second', now()->addDays(9)->toDateString(), Places::soon($s->id, 2)?->toDateString()); is('third', null, Places::soon($s->id, 3));

    // What products share.
    $m1 = $product('M1', 99); $m2 = $product('M2', null); $pool = Pool::create(['name' => 'RAM', 'size' => 16, 'unit' => 'GB']); $pool->parts()->create(['product_id' => $m1->id, 'takes' => 4]); $pool->parts()->create(['product_id' => $m2->id, 'takes' => 6]);
    is('all free', 16.0, Places::fill($pool)); is('what fits', [4, 2], [$stock($m1), $stock($m2)]);
    is('an order', null, $buy($d, [[$m1, 1]])); is('leaves less for both', [3, 2], [$stock($m1), $stock($m2)]);
    is('and another', null, $buy($d, [[$m2, 1]])); is('6 of 16 left', [1, 1], [$stock($m1), $stock($m2)]);
    $told = $buy($d, [[$m1, 1], [$m2, 1]]); is('both together do not fit', true, $told !== null); is('and nothing changed', [6.0, 1, 1], [Places::room($pool), $stock($m1), $stock($m2)]);
    $one = Service::where('product_id', $m2->id)->latest('id')->first(); $one->update(['status' => 'cancelled']); is('ending gives back', [3, 2], [$stock($m1), $stock($m2)]);
    $one = Service::where('product_id', $m1->id)->latest('id')->first(); $one->update(['quantity' => 3]); is('more of one', [1, 0], [$stock($m1), $stock($m2)]); $w = Places::line($a, $m2); $one->update(['status' => 'suspended']); is('stopped still takes', 0, $stock($m2)); is('waits', 'waits', $state($w));
    $m1->fresh()->increment('stock', 3); is('the shared number wins', 1, $stock($m1)); $one->update(['status' => 'cancelled']); is('kept from what they share', ['free', 10.0, 2, 1], [$state($w), Places::room($pool), $stock($m1), $stock($m2)]);
    is('they buy it', null, $buy($a, [[$m2, 1]])); is('right after', ['bought', 10.0, 2, 1], [$state($w), Places::room($pool), $stock($m1), $stock($m2)]);
    $pool->update(['size' => 3]); is('more sold than there is', -3.0, Places::fill($pool)); is('none', [0, 0], [$stock($m1), $stock($m2)]); $pool->update(['size' => 0.3]); Service::whereIn('product_id', [$m1->id, $m2->id])->update(['status' => 'cancelled']); $pool->parts()->where('product_id', $m1->id)->update(['takes' => 0.1]); Places::fill($pool); is('no wrong rounding', 3, $stock($m1));

    // Rules.
    $kid = Category::create(['name' => 'K', 'slug' => 'k-'.Str::lower(Str::random(6)), 'parent_id' => $cat->id]); $n1 = $product('N1', null); $n2 = $product('N2', null, $kid); $far = $product('Far', null, Category::create(['name' => 'F', 'slug' => 'f-'.Str::lower(Str::random(6))])); $e = $person();
    $rule = Rule::create(['name' => 'Small ones', 'categories' => [(string) $cat->id], 'most' => 2]); is('categories inside', true, Rules::products($rule)->contains($n2->id)); is('not others', false, Rules::products($rule)->contains($far->id));
    has('three are too many', 'Small ones', (string) $buy($e, [[$n1, 2], [$n2, 1]])); is('two are fine', null, $buy($e, [[$n1, 1], [$n2, 1]])); has('then none', ':'.' Small ones', (string) $buy($e, [[$n2, 1]])); is('others go on', null, $buy($e, [[$far, 1]]));
    Service::where('user_id', $e->id)->where('product_id', $n1->id)->first()->update(['status' => 'cancelled']); is('one ended: one more', null, $buy($e, [[$n1, 1]])); $rule->update(['most' => null, 'ever' => 3]); has('ever', 'Small ones', (string) $buy($e, [[$n1, 1]])); $rule->update(['is_on' => false]); is('off', null, $buy($e, [[$n1, 1]]));
    $rule->update(['is_on' => true, 'ever' => null, 'days' => 30]); $new = $person(null, 3); has('too new', '30', (string) $buy($new, [[$n1, 1]])); is('old enough', null, $buy($e, [[$n1, 1]]));
    $rule->update(['days' => null, 'needs' => [(string) $far->id]]); has('needs another', 'Far', (string) $buy($new, [[$n1, 1]])); $sv = $service($new, $far, 'pending'); has('not paid yet', 'Far', (string) $buy($new, [[$n1, 1]])); $sv->update(['status' => 'active']); is('has it', null, $buy($new, [[$n1, 1]]));
    Auth::login($e); $rule->update(['needs' => null, 'most' => 1]); is('the team may', true, (bool) $service($e, $n1)->exists); $rule->delete();

    // What people see.
    config(['app.locale' => 'en']); app()->setLocale('en'); $v = $product('Seen', 0); $w0 = Places::line($b, $v); Auth::login($a); $line = Livewire::test(Line::class, ['product' => $v->id]); has('sold out', 'Get in line', $line->html()); $line->call('join'); has('number', 'number 2 in line', $line->html()); $line->call('leave'); has('left', 'Get in line', $line->html());
    $page = Livewire::test(App\Livewire\Products\Show::class, ['category' => $cat, 'product' => $v->slug]); has('on its page', 'Get in line', $page->html()); $v->fresh()->update(['stock' => 4]); is('b first', 'free', $state($w0)); $page = Livewire::test(App\Livewire\Products\Show::class, ['category' => $cat, 'product' => $v->slug]); has('few left', 'Only 3 left', $page->html()); has('no line then', 'Get in line', $page->html(), false); $line = Livewire::test(Line::class, ['product' => $v->id])->call('join'); is('no line when there are some', 0, Wait::where('user_id', $a->id)->where('product_id', $v->id)->whereIn('state', ['waits', 'free'])->count());
    Auth::login($b); $mine = Livewire::test(Mine::class); has('mine', 'Seen', $mine->html()); has('kept until', 'kept for you until', $mine->html()); $mine->call('leave', $w0->id); has('given on', 'Seen', $mine->html(), false); $w9 = Places::line($a, $product('Other', 0)); $mine->call('leave', $w9->id); is('not somebody else’s', 'waits', $state($w9));
    Auth::logout(); $line = Livewire::test(Line::class, ['product' => $w9->product_id]); has('a guest signs in', 'Sign in', $line->html()); $line->call('join'); is('no guest in line', 1, Wait::where('product_id', $w9->product_id)->count());
    $hidden = $product('Hidden', 0); $hidden->update(['hidden' => true]); Auth::login($a); Livewire::test(Line::class, ['product' => $hidden->id])->call('join'); is('no line for a hidden one', 0, Wait::where('product_id', $hidden->id)->count());
    foreach (['ar', 'de', 'es', 'fr', 'ru', 'zh'] as $l) { app()->setLocale($l); has("words in $l", 'bxstock::', Livewire::test(Line::class, ['product' => $w9->product_id])->html(), false); } app()->setLocale('en');
    Auth::login($a); Livewire::test(App\Livewire\Dashboard::class)->assertSeeHtml('Other');

    // The team.
    $role = Role::firstOrCreate(['name' => 'admin'], ['permissions' => ['*']]); $boss = $person($role->id); Auth::login($boss); $keep = $request = request(); Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    $t = Livewire::test(ManageWaits::class); has('waiting list', 'Other', $t->html()); $t->callTableAction('first', $w9->fresh()); is('kept by hand', 'free', $state($w9)); is('never below nothing', 0, (int) DB::table('products')->where('id', $w9->product_id)->value('stock')); $t->callTableAction('out', $w9->fresh()); is('taken out', 'left', $state($w9));
    $t = Livewire::test(ManagePools::class); has('pools', 'RAM', $t->html()); $t = Livewire::test(ManageRules::class)->mountAction('create'); foreach (['name' => 'By form', 'products' => [$n1->id], 'most' => 4] as $k => $val) { $t->set("mountedActions.0.data.$k", $val); } $t->callMountedAction(); is('no mistakes in the form', [], $t->errors()->toArray()); is('rule by form', 4, Rule::where('name', 'By form')->first()?->most);
    $t = Livewire::test(ManageRules::class)->mountAction('create'); $t->set('mountedActions.0.data.name', 'For nothing')->callMountedAction(); is('a rule needs products', 0, Rule::where('name', 'For nothing')->count());
    $f1 = $product('F1', 7); $t = Livewire::test(ManagePools::class)->mountAction('create'); $row = array_key_first($t->get('mountedActions.0.data.parts')); foreach (['name' => 'Disk', 'size' => 100, 'unit' => 'GB', "parts.$row.product_id" => $f1->id, "parts.$row.takes" => 30] as $k => $val) { $t->set("mountedActions.0.data.$k", $val); } $t->callMountedAction(); is('no mistakes', [], $t->errors()->toArray()); is('shared stock by form', 3, $stock($f1));
    Filament\Facades\Filament::setCurrentPanel(null);

    // Turned off, forgotten.
    $z = $product('Zed', 0); $w = Places::line($a, $z); $z->fresh()->update(['stock' => 1]); is('kept', ['free', 0], [$state($w), $stock($z)]); $mineExt = Extension::where('extension', 'BloxentStock')->first(); $mineExt->update(['enabled' => false]); is('off gives all back', ['waits', 1], [$state($w), $stock($z)]); $mineExt->update(['enabled' => true]); Places::give(); is('and on again', ['free', 0], [$state($w), $stock($z)]);
    is('data of a person', true, count(Event::dispatch('bxguard.data', [$a])) > 0); Event::dispatch('bxguard.forget', [$a]); is('forgotten', 0, Wait::where('user_id', $a->id)->count()); is('their place is free', 1, $stock($z));
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1200)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
