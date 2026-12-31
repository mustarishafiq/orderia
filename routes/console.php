<?php

use App\Models\Import;
use App\Support\BasketDesk;
use App\Support\DemoEnd;
use App\Support\ExportDesk;
use App\Support\HookDesk;
use App\Support\Trail;
use App\Support\WaitDesk;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => DemoEnd::run())->everyMinute()->name('demo:end');
Schedule::command('courier:sync')->everyFifteenMinutes()->withoutOverlapping(30);
Schedule::command('market:sync')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('chats:sync')->everyMinute()->withoutOverlapping(15);
Schedule::command('stores:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('messages:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('webhooks:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('messages:send --check')->hourlyAt(20)->withoutOverlapping(10);
Schedule::command('alerts:send')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('alerts:send --daily')->dailyAt('08:00')->withoutOverlapping(60);
Schedule::command('orders:expire')->hourlyAt(35)->withoutOverlapping(30);
Schedule::command('payments:sync')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('billing:sync')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('billing:sync --remind')->dailyAt('09:10')->withoutOverlapping(60);
Schedule::command('einvoice:sync')->everyMinute()->withoutOverlapping(10);
Schedule::command('einvoice:sync --books')->hourlyAt(50)->withoutOverlapping(30);
Schedule::command('points:tidy')->dailyAt('02:40')->withoutOverlapping(60);
Schedule::command('orderia:backup')->dailyAt('03:00')->withoutOverlapping(180);
Schedule::call(fn () => Trail::prune())->dailyAt('03:50')->name('activity:prune');
Schedule::call(fn () => BasketDesk::prune())->dailyAt('03:35')->name('baskets:prune');
Schedule::call(fn () => WaitDesk::prune())->dailyAt('03:30')->name('waits:prune');
Schedule::call(fn () => HookDesk::prune())->dailyAt('03:45')->name('webhooks:prune');
Schedule::call(fn () => ExportDesk::tidy())->hourlyAt(25)->name('export:tidy');
Schedule::call(fn () => Import::tidy())->dailyAt('03:40')->name('import:tidy');
