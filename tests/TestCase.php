<?php

namespace Tests;

use App\Models\Order;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Support\OrderDesk;
use App\Support\Tenant;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Satu kedai lengkap: admin, jualan, stor dan satu produk dengan 10 unit. */
    protected function shop(string $n = 'A', int $stock = 10): object
    {
        $team = Team::create(['name' => "Kedai $n"]);
        $this->in($team);
        $user = fn ($role) => User::create(['team_id' => $team->id, 'name' => ucfirst($role)." $n", 'role' => $role, 'email' => strtolower("$role.$n@contoh.test"), 'password' => 'rahsia123']);
        $s = (object) ['team' => $team, 'admin' => $user('admin'), 'sales' => $user('sales'), 'store' => $user('store')];
        $s->p = Product::create(['name' => "Sambal $n", 'variant' => '240 g', 'sku' => 'SG-240', 'price' => 1890, 'cost' => 900, 'low_at' => 3]);
        $stock && OrderDesk::adjust($s->p, $stock, false, $s->admin);

        return $s;
    }

    protected function form(array $x = []): array
    {
        return $x + ['channel' => 'whatsapp', 'token' => uniqid('t', true), 'pay' => 'cod', 'name' => 'Siti Hajar', 'phone' => '012-345 6789', 'address' => '22, Jalan Contoh 4', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'courier' => 'jt', 'shipping' => '8.00', 'discount' => '0'];
    }

    protected function order(object $s, int $qty = 1, array $x = []): Order
    {
        $this->in($s->team);

        return OrderDesk::create($x + ['shipping' => 800, 'discount' => 0, 'phone' => '60123456789'] + $this->form(), [$s->p->id => $qty], $s->sales);
    }

    /** Setiap orang guna peranti sendiri, jadi tukar orang bermaksud sesi baru. */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        if (auth()->id() !== $user->getAuthIdentifier()) {
            $this->flushSession();
        }

        return parent::actingAs($user, $guard);
    }

    protected function in(Team $t): void
    {
        app(Tenant::class)->id = $t->id;
    }
}
