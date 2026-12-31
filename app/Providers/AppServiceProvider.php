<?php

namespace App\Providers;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
    }

    public function boot(): void
    {
        Trail::listen();
        Model::preventLazyLoading(! $this->app->isProduction());
        if ($p = config('app.trusted_proxies')) {
            TrustProxies::at($p === '*' ? '*' : array_map('trim', explode(',', $p)));
        }
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject(__('Change your :config password', ['config' => config('app.name')]))->greeting(__('Hi :user', ['user' => $user->name]))
            ->line(__('Press the button below to set a new password. The link expires in one hour.'))
            ->action(__('Change password'), route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line(__('If you did not ask for this, ignore this e-mail.'))->salutation(config('app.name')));
        // Bahasa yang baru dipilih di skrin log masuk jadi pilihan akaun. Pilihan lama dalam browser
        // hanya dipakai untuk akaun yang belum memilih, sebab browser tu mungkin dikongsi.
        Event::listen(function (Login $e) {
            $new = session()->pull(SetLocale::COOKIE) ?? $e->user->locale ?? SetLocale::chosen(request());
            $new === $e->user->locale || $e->user->forceFill(['locale' => $new])->save();
        });
        // SQLite dengan PHP bawah 8.4 abaikan transaction_mode IMMEDIATE, jadi dua orang yang menyimpan serentak
        // boleh gagal dengan "database is locked". Tulisan kosong ini ambil kunci di awal dan menunggu giliran.
        Event::listen(function (TransactionBeginning $e) {
            if (PHP_VERSION_ID < 80400 && $e->connection->getDriverName() === 'sqlite' && $e->connection->transactionLevel() === 1) {
                try {
                    $e->connection->getPdo()->exec('update teams set id = id where 0');
                } catch (\PDOException $x) {
                    str_contains($x->getMessage(), 'no such table') || throw $x;
                }
            }
        });
        Gate::define('admin', fn ($user) => $user->isAdmin());
        // Senarai yang dibenarkan, supaya peranan baru tak masuk ke halaman kedai tanpa sengaja.
        Gate::define('staff', fn ($user) => in_array($user->role, User::ROLES, true));
        // Pemilik sistem, dilantik dengan orderia:owner. Bukan peranan dalam kedai.
        Gate::define('operator', fn ($user) => $user->operator && $user->active && $user->isAdmin());
        Gate::define('agent', fn ($user) => $user->isAgent());
        Gate::define('commission', fn ($user) => in_array($user->role, ['admin', 'sales', 'agent'], true));
        Gate::define('sales', fn ($user) => in_array($user->role, ['admin', 'sales'], true));
        Gate::define('stock', fn ($user) => in_array($user->role, ['admin', 'store'], true));
        RateLimiter::for('masuk', fn (Request $r) => [
            Limit::perMinute(6)->by(Str::lower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
        // Dikira ikut akaun, sebab satu gudang mungkin kongsi satu alamat internet.
        RateLimiter::for('langkah', fn (Request $r) => [Limit::perMinute(10)->by('langkah|'.($r->user()?->id ?? $r->session()->getId())), Limit::perMinute(60)->by('langkah|'.$r->ip())]);
        RateLimiter::for('awam', fn (Request $r) => Limit::perMinute(120)->by('awam|'.$r->ip()));
        // Orang tak boleh meneka nombor telefon untuk satu order, walaupun dari banyak tempat.
        RateLimiter::for('cari-order', fn (Request $r) => [
            Limit::perMinute(8)->by('cari|'.$r->ip()),
            Limit::perHour(40)->by('cari|'.$r->route('code').'|'.preg_replace('/\D/', '', is_string($r->input('number')) ? substr($r->input('number'), 0, 20) : '')),
        ]);
        // Kedai online. Ramai pembeli boleh berkongsi satu alamat IP telefon, jadi hadnya lebih longgar untuk melihat.
        RateLimiter::for('kedai', fn (Request $r) => Limit::perMinute(300)->by('kedai|'.$r->ip()));
        RateLimiter::for('kedai-gambar', fn (Request $r) => Limit::perMinute(1500)->by('gambar|'.$r->ip()));
        RateLimiter::for('kedai-simpan', fn (Request $r) => [Limit::perMinute(40)->by('simpan|'.$r->ip()), Limit::perHour(300)->by('simpan|'.$r->ip())]);
        RateLimiter::for('kedai-tunggu', fn (Request $r) => [Limit::perMinute(20)->by('tunggu|'.$r->ip()), Limit::perHour(200)->by('tunggu|'.$r->ip())]);
        RateLimiter::for('kedai-kod', fn (Request $r) => Limit::perMinute(20)->by('kod|'.$r->ip()));
        // Setiap order menempah stok dan mungkin menghantar mesej, jadi satu nombor telefon tak boleh dibanjiri.
        RateLimiter::for('kedai-beli', fn (Request $r) => [
            Limit::perMinute(10)->by('beli|'.$r->ip()), Limit::perHour(60)->by('beli|'.$r->ip()),
            Limit::perHour(10)->by('beli|'.$r->route('slug').'|'.telefon(is_string($r->input('phone')) ? substr($r->input('phone'), 0, 25) : '')),
        ]);
        // Setiap tekanan memanggil Billplz atau CHIP, jadi satu order tak boleh ditekan berpuluh kali.
        RateLimiter::for('bayar', fn (Request $r) => [Limit::perMinute(6)->by('bayar|'.$r->route('key')), Limit::perMinute(30)->by('bayar|'.$r->ip())]);
        RateLimiter::for('api', fn (Request $r) => [Limit::perMinute(120)->by('api|'.hash('sha256', (string) $r->bearerToken())), Limit::perMinute(600)->by('api|'.$r->ip())]);
        RateLimiter::for('daftar', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
    }
}
