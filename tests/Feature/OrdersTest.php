<?php

namespace Tests\Feature;

use App\Enums\DeliveryMethod;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Order;
use App\Models\PricingSetting;
use App\Models\Printer;
use App\Models\Quote;
use App\Models\User;
use App\Support\Quotes\QuoteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    private function order(array $attributes = []): Order
    {
        $customer = Customer::create(['name' => 'Vmyth OÜ', 'is_company' => true, 'email' => 'rachel@example.com', 'language' => 'en']);

        return Order::createWithNumber([
            'customer_id' => $customer->id,
            'title' => 'Kaablihoidikud',
            'source' => OrderSource::Email,
            'received_at' => now(),
            ...$attributes,
        ]);
    }

    private function orderWithItem(): Order
    {
        $order = $this->order();
        $order->items()->create([
            'name' => 'Kaablihoidik', 'quantity' => 75, 'materials' => 'PETG',
            'cost' => 62.59, 'total_price' => 125.18, 'print_minutes' => 4876, 'plates' => 5, 'grams' => 1095.81,
            'calculation' => ['result' => ['labor_minutes' => 25, 'material' => 30.13, 'machine' => 15.45], 'rates' => ['labor_rate' => 40]],
        ]);

        return $order;
    }

    public function test_order_numbers_run_per_year(): void
    {
        $this->assertSame('PC-2026-001', $this->order()->number);
        $this->assertSame('PC-2026-002', $this->order()->number);

        Carbon::setTestNow('2027-01-02 09:00:00');
        $this->assertSame('PC-2027-001', $this->order()->number);
    }

    public function test_pages_render(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->orderWithItem();

        $this->get(route('orders.index'))->assertOk()->assertSee('PC-2026-001');
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Kaablihoidik');
        $this->get(route('customers.index'))->assertOk()->assertSee('Vmyth OÜ');
    }

    public function test_guest_cannot_open_orders_or_pdf(): void
    {
        $this->get(route('orders.index'))->assertRedirect(route('login'));
        $this->get('/pakkumised/1/pdf')->assertRedirect(route('login'));
    }

    public function test_new_order_with_new_customer(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::orders.index')
            ->call('create')
            ->set('customer_mode', 'uus')
            ->set('new_name', 'Mari Maasikas')
            ->set('new_email', 'mari@example.com')
            ->set('title', 'Lillepotid')
            ->set('source', 'facebook')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('orders.show', Order::first()));

        $order = Order::with('customer')->first();
        $this->assertSame('PC-2026-001', $order->number);
        $this->assertSame('Mari Maasikas', $order->customer->name);
        $this->assertSame(OrderStatus::Inquiry, $order->status);
        $this->assertSame(OrderSource::Facebook, $order->source);
    }

    public function test_new_order_needs_a_customer(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::orders.index')
            ->set('customer_mode', 'olemas')
            ->set('title', 'Midagi')
            ->call('save')
            ->assertHasErrors(['customer_id']);
    }

    public function test_calculator_saves_item_to_order_and_recalculates(): void
    {
        $this->actingAs(User::factory()->create());
        PricingSetting::current()->update(['labor_rate' => 35, 'setup_minutes' => 5]);
        $material = Material::create(['name' => 'PLA', 'price_per_kg' => 20]);
        $printer = Printer::create([
            'name' => 'Test', 'purchase_price' => 2000, 'annual_maintenance' => 150,
            'lifetime_years' => 3, 'utilization_percent' => 50, 'power_watts' => 200,
        ]);
        $order = $this->order();

        Livewire::withQueryParams(['tellimus' => $order->id])
            ->test('pages::calculator.index')
            ->assertSet('order_id', $order->id)
            ->set('printer_id', $printer->id)
            ->set('lines.0.material_id', $material->id)
            ->set('lines.0.grams', '300')
            ->set('print_hours', '7')
            ->set('item_name', 'Konsool')
            ->call('saveToOrder')
            ->assertHasNoErrors()
            ->assertRedirect(route('orders.show', $order));

        $item = $order->items()->first();
        $this->assertSame('Konsool', $item->name);
        $this->assertSame('PLA', $item->materials);
        $this->assertSame('11.76', $item->cost);
        $this->assertSame('23.52', $item->total_price);
        $this->assertSame(420, $item->print_minutes);
        $this->assertSame('300', $item->calculation['inputs']['lines'][0]['grams']);
        $this->assertEquals(35, $item->calculation['rates']['labor_rate']);

        // „Arvuta uuesti“ taastab sisendid ja uuendab sama detaili
        Livewire::withQueryParams(['detail' => $item->id])
            ->test('pages::calculator.index')
            ->assertSet('order_id', $order->id)
            ->assertSet('item_name', 'Konsool')
            ->assertSet('print_hours', '7')
            ->call('selectMargin', 70)
            ->call('saveToOrder')
            ->assertHasNoErrors();

        $this->assertSame(1, $order->items()->count());
        $this->assertSame('39.20', $item->fresh()->total_price);
    }

    public function test_quote_pdf_is_created_with_chosen_validity(): void
    {
        $this->actingAs($user = User::factory()->create());
        PricingSetting::current()->update(['company_name' => 'Printcraft OÜ', 'company_reg_code' => '12345678']);
        $order = $this->orderWithItem();

        Livewire::test('pages::orders.show', ['order' => $order])
            ->assertSet('quote_language', 'en')
            ->set('quote_valid_days', 7)
            ->set('quote_lead_time', '5 working days')
            ->call('createQuote')
            ->assertHasNoErrors()
            ->assertDispatched('open-pdf');

        $quote = Quote::first();
        $this->assertSame('PC-2026-001', $quote->number);
        $this->assertSame(7, $quote->valid_days);
        $this->assertSame('2026-12-22', $quote->valid_until->toDateString());
        $this->assertSame('125.18', $quote->total);
        $this->assertSame($user->id, $quote->created_by);
        Storage::disk('local')->assertExists('quotes/PC-2026-001.pdf');
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get('quotes/PC-2026-001.pdf'));

        $order->refresh();
        $this->assertSame(OrderStatus::Quoted, $order->status);
        $this->assertNotNull($order->answered_at);

        $this->get(route('quotes.pdf', $quote))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_quote_validity_must_be_3_7_or_14_days(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->orderWithItem();

        Livewire::test('pages::orders.show', ['order' => $order])
            ->set('quote_valid_days', 30)
            ->call('createQuote')
            ->assertHasErrors(['quote_valid_days']);

        $this->expectException(InvalidArgumentException::class);
        QuoteBuilder::create($order, 30, 'et', null, null, null, null);
    }

    public function test_second_quote_gets_version_suffix_and_keeps_old_prices(): void
    {
        $order = $this->orderWithItem();

        $first = QuoteBuilder::create($order, 14, 'et', null, null, null, null);
        $order->items()->first()->update(['total_price' => 150]);
        $second = QuoteBuilder::create($order->fresh(), 3, 'et', null, null, null, null);

        $this->assertSame('PC-2026-001', $first->number);
        $this->assertSame('PC-2026-001-2', $second->number);
        $this->assertSame('125.18', $first->fresh()->total);
        $this->assertSame('150.00', $second->total);
    }

    public function test_quote_needs_items(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->order();

        Livewire::test('pages::orders.show', ['order' => $order])
            ->call('createQuote')
            ->assertHasErrors(['quote']);

        $this->assertSame(0, Quote::count());
    }

    public function test_actual_labor_and_failed_attempts_lower_margin(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->orderWithItem();
        $item = $order->items()->first();

        $this->assertNull($item->actualMargin());

        Livewire::test('pages::orders.show', ['order' => $order])
            ->call('editItem', $item->id)
            ->set('item_actual_labor', '55')
            ->set('item_failed', '1')
            ->call('saveItem')
            ->assertHasNoErrors();

        $item->refresh();
        // 62.59 + 30 min × 40 €/h + 1 plaat × (30.13 + 15.45) / 5
        $this->assertEqualsWithDelta(62.59 + 20 + 9.116, $item->actualCost(), 0.001);
        $this->assertLessThan($item->margin(), $item->actualMargin());
    }

    public function test_order_fields_and_status_are_saved(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->order();

        Livewire::test('pages::orders.show', ['order' => $order])
            ->set('status', 'kinnitatud')
            ->set('due_date', '2026-12-20')
            ->call('save')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame('2026-12-20', $order->due_date->toDateString());
        $this->assertNotNull($order->answered_at);
    }
    public function test_line_can_be_added_by_hand_without_calculator(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->order();

        Livewire::test('pages::orders.show', ['order' => $order])
            ->assertSee('Lisa käsitsi')
            ->call('addManualItem')
            ->set('item_name', '3D-modelleerimine')
            ->set('item_quantity', '3')
            ->set('item_unit_price', '12.50')
            ->set('item_cost', '10')
            ->call('saveItem')
            ->assertHasNoErrors()
            ->assertSee('3D-modelleerimine');

        $item = $order->items()->firstOrFail();
        $this->assertTrue($item->isManual());
        $this->assertSame('37.50', $item->total_price);
        $this->assertSame('10.00', $item->cost);
        $this->assertSame(12.5, $item->unitPrice());

        Livewire::test('pages::orders.show', ['order' => $order])
            ->call('editItem', $item->id)
            ->assertSet('item_manual', true)
            ->assertSet('item_unit_price', '12.5')
            ->set('item_quantity', '4')
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertSame('50.00', $item->fresh()->total_price);
        $this->assertSame(1, $order->items()->count());

        // Hinna ja nimeta ei saa
        Livewire::test('pages::orders.show', ['order' => $order])
            ->call('addManualItem')
            ->call('saveItem')
            ->assertHasErrors(['item_name', 'item_unit_price']);
    }
    public function test_printed_pieces_are_tracked_per_item_and_order(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->order(['status' => OrderStatus::Confirmed]);
        $lynx = $order->items()->create(['name' => 'Ilves', 'quantity' => 20, 'calculation' => []]);
        $stand = $order->items()->create(['name' => 'Alus', 'quantity' => 5, 'calculation' => []]);

        $component = Livewire::test('pages::orders.show', ['order' => $order])
            ->assertSee('Prinditud')
            ->call('setPrinted', $lynx->id, '4');

        $this->assertSame(4, $lynx->fresh()->printed_quantity);
        // Esimene prinditud tükk viib kinnitatud tellimuse printimisele
        $this->assertSame(OrderStatus::Printing, $order->fresh()->status);
        $this->assertSame(['done' => 4, 'total' => 25, 'percent' => 16], $order->fresh()->load('items')->progress());

        $component->call('addPrinted', $lynx->id, 1)
            ->call('addPrinted', $stand->id, -1)
            ->call('setPrinted', $stand->id, '99');

        $this->assertSame(5, $lynx->fresh()->printed_quantity);
        $this->assertSame(5, $stand->fresh()->printed_quantity);

        $component->call('setPrinted', $lynx->id, '20')
            ->assertSee('Märgi valmis')
            ->call('markReady');

        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $this->assertSame(100, $order->fresh()->load('items')->progress()['percent']);

        $this->get(route('orders.index', ['staatus' => 'koik']))->assertOk()->assertSee('25/25');
    }
    public function test_delivery_note_pdf_has_items_without_prices(): void
    {
        $order = $this->orderWithItem();
        $this->get(route('orders.delivery-note', $order))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::orders.show', ['order' => $order])->assertSee('Saateleht');

        $response = $this->get(route('orders.delivery-note', $order));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        // Failinimi kliendi keeles (Saateleht / Delivery note)
        $this->assertStringContainsString($order->number.'.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame(
            ($order->customer->language === 'en' ? 'Delivery note ' : 'Saateleht ').$order->number.'.pdf',
            \App\Support\Quotes\DeliveryNoteBuilder::fileName($order),
        );

        $lines = \App\Support\Quotes\DeliveryNoteBuilder::lines($order->fresh());
        $this->assertSame([['name' => 'Kaablihoidik', 'materials' => 'PETG', 'quantity' => 75]], $lines);

        // Ilma detailideta saatelehte pole
        $this->get(route('orders.delivery-note', $this->order()))->assertNotFound();
    }

    public function test_shipping_is_a_separate_quote_line_and_sets_count_as_one_piece(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = $this->order(['status' => OrderStatus::Confirmed, 'delivery_method' => DeliveryMethod::ParcelLocker]);
        $set = $order->items()->create(['name' => 'Tahvelarvuti hoidja', 'quantity' => 1, 'parts_per_unit' => 2, 'total_price' => 27.93, 'cost' => 13.96, 'calculation' => []]);
        $order->items()->create(['name' => 'Modelleerimine', 'quantity' => 1, 'total_price' => 20, 'calculation' => ['manual' => true, 'unit_price' => 20]]);

        $component = Livewire::test('pages::orders.show', ['order' => $order])
            ->set('quote_shipping', '5,00')
            ->assertHasNoErrors();

        $this->assertSame('5.00', $order->fresh()->shipping_price);
        $this->assertSame(52.93, round($order->fresh()->load('items')->total(), 2));

        // Prinditakse 2 detaili; käsitsi rida (modelleerimine) printimise järge ei mõjuta
        $this->assertSame(['done' => 0, 'total' => 2, 'percent' => 0], $order->fresh()->load('items')->progress());
        $component->call('setPrinted', $set->id, '5');
        $this->assertSame(2, $set->fresh()->printed_quantity);

        $component->call('createQuote')->assertHasNoErrors();
        $quote = $order->quotes()->first();
        $this->assertSame('5.00', $quote->shipping);
        $this->assertSame('52.93', $quote->total);
        $this->assertCount(2, $quote->lines);
        $this->assertSame(1, $quote->lines[0]['quantity']);
    }
}
