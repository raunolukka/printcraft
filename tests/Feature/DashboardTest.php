<?php

namespace Tests\Feature;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Order;
use App\Models\User;
use App\Support\Dashboard\DashboardStats;
use App\Support\Dashboard\StockStats;
use App\Support\Quotes\QuoteBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    private function order(string $title, float $price, int $quantity = 10, int $minutes = 120): Order
    {
        $customer = Customer::firstOrCreate(['name' => 'Klient']);
        $order = Order::createWithNumber([
            'customer_id' => $customer->id, 'title' => $title, 'source' => OrderSource::Email, 'received_at' => now(),
        ]);
        $order->items()->create([
            'name' => $title, 'quantity' => $quantity, 'cost' => $price / 2, 'total_price' => $price,
            'print_minutes' => $minutes, 'plates' => 1, 'grams' => 100, 'calculation' => [],
        ]);

        return $order;
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_quotes_and_wins_by_month_of_first_quote(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');
        $won = $this->order('Võidetud', 200);
        QuoteBuilder::create($won, 7, 'et', null, null, null, null);
        $won->update(['status' => OrderStatus::Confirmed]);

        Carbon::setTestNow('2026-12-02 10:00:00');
        $lost = $this->order('Ootel', 100);
        QuoteBuilder::create($lost, 7, 'et', null, null, null, null);

        // Teine pakkumine samale tellimusele: arvesse läheb viimane summa, kuu jääb esimese järgi
        $lost->items()->first()->update(['total_price' => 150]);
        QuoteBuilder::create($lost->fresh(), 7, 'et', null, null, null, null);

        $stats = (new DashboardStats(CarbonImmutable::parse('2026-12-15')))->quotes();

        $this->assertSame(200.0, $stats['offered'][10]);
        $this->assertSame(200.0, $stats['won'][10]);
        $this->assertSame(150.0, $stats['offered'][11]);
        $this->assertSame(0.0, $stats['won'][11]);
        $this->assertSame(2, $stats['offered_count']);
        $this->assertSame(1, $stats['won_count']);
    }

    public function test_printed_parts_and_hours_use_completion_month(): void
    {
        Carbon::setTestNow('2026-10-05 10:00:00');
        $order = $this->order('Valmis', 100, quantity: 25, minutes: 300);
        $order->update(['status' => OrderStatus::Ready]);
        $this->assertNotNull($order->fresh()->completed_at);

        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->order('Pooleli', 100)->update(['status' => OrderStatus::Printing]);

        $printed = (new DashboardStats(CarbonImmutable::parse('2026-12-15')))->printed();

        $this->assertSame(25, $printed['parts'][9]);
        $this->assertSame(5.0, $printed['hours'][9]);
        $this->assertSame(25, array_sum($printed['parts']));
        $this->assertSame(1, $printed['plates'][9]);
        $this->assertSame(0.1, $printed['kg'][9]);
    }

    public function test_failed_attempts_add_plates_time_and_material(): void
    {
        $order = $this->order('Katsetega', 100, quantity: 10, minutes: 120);
        $order->items()->first()->update(['plates' => 2, 'grams' => 200, 'failed_attempts' => 1]);
        $order->update(['status' => OrderStatus::Ready]);

        $printed = (new DashboardStats(CarbonImmutable::parse('2026-12-15')))->printed();

        // 2 plaati + 1 ebaõnnestunud = 3; aeg ja materjal plaadi keskmise järgi × 1,5
        $this->assertSame(3, $printed['plates'][11]);
        $this->assertSame(3.0, $printed['hours'][11]);
        $this->assertSame(0.3, $printed['kg'][11]);

        $this->actingAs(User::factory()->create());
        $this->get(route('dashboard'))->assertOk()->assertSee('Prinditud plaadid')->assertSee('Kulunud materjal');
    }

    public function test_reopening_an_order_clears_completion(): void
    {
        $order = $this->order('Tagasi', 50);
        $order->update(['status' => OrderStatus::Ready]);
        $order->update(['status' => OrderStatus::Printing]);

        $this->assertNull($order->fresh()->completed_at);
    }

    public function test_current_work_puts_overdue_first(): void
    {
        $later = $this->order('Hiljem', 10);
        $later->update(['due_date' => '2026-12-30', 'status' => OrderStatus::Confirmed]);
        $overdue = $this->order('Hilinenud', 10);
        $overdue->update(['due_date' => '2026-12-10', 'status' => OrderStatus::Printing]);
        $this->order('Tühistatud', 10)->update(['status' => OrderStatus::Cancelled]);

        $stats = new DashboardStats;
        $work = $stats->currentWork();

        $this->assertSame(['Hilinenud', 'Hiljem'], $work->pluck('title')->all());
        $this->assertSame(1, $stats->openByStatus()['printimisel']);
        $this->assertArrayNotHasKey('tuhistatud', $stats->openByStatus());
    }

    public function test_dashboard_page_renders_charts(): void
    {
        $this->actingAs(User::factory()->create());
        $this->order('Kaablihoidikud', 120);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Praegune töö')
            ->assertSee('Pakkumised ja võidetud')
            ->assertSee('Prinditud detailid')
            ->assertSee('Kaablihoidikud');
    }
    public function test_stock_value_and_charts(): void
    {
        $this->actingAs(User::factory()->create());
        $black = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'Black', 'color_hex' => '#000000', 'price_per_kg' => 7.12]);
        $white = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'White', 'price_per_kg' => 8]);
        $asa = Material::create(['brand' => 'Bambu Lab', 'type' => 'ASA', 'color_name' => 'Gray', 'price_per_kg' => 12.6, 'roll_grams' => 1000]);
        $noPrice = Material::create(['brand' => 'eSun', 'type' => 'PLA+', 'color_name' => 'White', 'roll_grams' => 750]);
        $white->update(['type' => 'petg basic']);
        $draft = Material::create(['brand' => 'Bambu Lab', 'type' => 'TPU 75A', 'color_name' => 'Red', 'price_per_kg' => 24.03, 'is_draft' => true]);
        $black->adjustStock(10);
        $white->adjustStock(1);
        $asa->adjustStock(2);
        $noPrice->adjustStock(2);
        $draft->adjustStock(1);
        Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Basic', 'color_name' => 'Pink', 'price_per_kg' => 7.57]);

        $stats = StockStats::make();
        $summary = $stats->summary();

        // 10 × 7,12 + 1 × 8 + 2 × 12,60 = 104,40 (hinnata rullid ja mustand ei lähe arvesse)
        $this->assertSame(104.4, $summary['value']);
        $this->assertSame(15, $summary['rolls']);
        $this->assertSame(14.5, $summary['kg']);
        $this->assertSame(4, $summary['products']);
        $this->assertSame(1, $summary['out']);
        $this->assertSame(2, $summary['unpriced_rolls']);
        $this->assertSame(1, $summary['drafts']);

        $this->assertSame(['PETG Basic', 'ASA', 'PLA+'], array_column($stats->byType(), 'label'));
        $this->assertSame(79.2, $stats->byType()[0]['value']);
        $this->assertSame('Bambu Lab PETG Basic Black', $stats->products()[0]['label']);
        $this->assertSame(['Bambu Lab PLA Basic Pink', 'Bambu Lab petg basic White'], $stats->low()->pluck('name')->all());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Lao väärtus km-ta')
            ->assertSee('104 €', false)
            ->assertSee('Väärtus materjali kaupa')
            ->assertSee('Otsas või viimane rull');
    }
}
