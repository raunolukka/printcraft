<?php

namespace Tests\Feature;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class PublicWallLettersTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_the_form(): void
    {
        $this->get(route('public.wall-letters'))
            ->assertOk()
            ->assertSee('Seinatähed sinu tekstiga')
            ->assertSee('Lobster')
            ->assertSee('Saada päring');
    }

    public function test_inquiry_becomes_an_order_with_choices(): void
    {
        Mail::fake();

        $component = Livewire::test('pages::public.wall-letters');
        $this->travel(10)->seconds();
        $component
            ->set('text', 'kodu')
            ->set('case_mode', 'upper')
            ->set('font', 'serif')
            ->set('height', 150)
            ->set('color', 'valge')
            ->set('name', 'Mari Maasikas')
            ->set('email', 'mari@example.com')
            ->set('note', 'Elutuppa')
            ->call('submit')
            ->assertHasNoErrors();

        $order = Order::with('customer')->sole();
        $component->assertSet('sent_number', $order->number);
        $this->assertSame(OrderStatus::Inquiry, $order->status);
        $this->assertSame(OrderSource::Website, $order->source);
        $this->assertSame('Seinatähed „KODU“', $order->title);
        $this->assertSame('KODU', $order->wall_letters['text']);
        $this->assertSame(4, $order->wall_letters['letters']);
        $this->assertSame('valge', $order->wall_letters['color']);
        $this->assertStringContainsString('Märkus: Elutuppa', $order->description);
        // Käibemaksu pole (Printcraft ei ole km-kohustuslane): 4 × 4,80 €
        $this->assertStringContainsString('19,20', $order->description);
        $this->assertStringNotContainsString('km-ga', $order->description);
        $this->assertSame('Mari Maasikas', $order->customer->name);
        $this->assertSame('mari@example.com', $order->customer->email);
    }

    public function test_known_email_reuses_the_customer(): void
    {
        Mail::fake();
        $customer = Customer::create(['name' => 'Mari', 'email' => 'mari@example.com']);

        $component = Livewire::test('pages::public.wall-letters');
        $this->travel(10)->seconds();
        $component->set('text', 'Kodu')->set('name', 'Mari M')->set('email', 'mari@example.com')->set('phone', '5555 5555')
            ->call('submit')->assertHasNoErrors();

        $this->assertSame($customer->id, Order::sole()->customer_id);
        $this->assertSame('5555 5555', $customer->fresh()->phone);
        $this->assertSame(1, Customer::count());
    }

    public function test_contact_is_required(): void
    {
        $component = Livewire::test('pages::public.wall-letters');
        $this->travel(10)->seconds();
        $component->set('text', 'Kodu')->set('name', 'Mari')
            ->call('submit')
            ->assertHasErrors(['email', 'phone']);

        $this->assertSame(0, Order::count());
    }

    public function test_robots_are_ignored(): void
    {
        $component = Livewire::test('pages::public.wall-letters');
        $this->travel(10)->seconds();
        $component->set('text', 'Kodu')->set('name', 'Bot')->set('email', 'bot@example.com')->set('website', 'http://spam.example')
            ->call('submit')
            ->assertSet('sent_number', '—');

        $this->assertSame(0, Order::count());
    }

    public function test_too_fast_submit_is_refused(): void
    {
        Livewire::test('pages::public.wall-letters')
            ->set('text', 'Kodu')->set('name', 'Mari')->set('email', 'mari@example.com')
            ->call('submit')
            ->assertHasErrors('text');

        $this->assertSame(0, Order::count());
    }

    public function test_generator_opens_with_the_inquiry(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::createWithNumber([
            'customer_id' => Customer::create(['name' => 'Mari'])->id,
            'title' => 'Seinatähed „KODU“',
            'received_at' => now(),
            'wall_letters' => ['text' => 'KODU', 'font' => 'serif', 'case_mode' => 'asis', 'height' => 150, 'color' => 'valge', 'letters' => 4],
        ]);

        $this->get(route('orders.show', $order))->assertSee('Ava seinatähtede generaatoris');

        $component = Livewire::withQueryParams(['tellimus' => $order->id])->test('pages::wall-letters.index')
            ->assertSet('order_id', $order->id);
        $prefill = $component->instance()->config['prefill'];
        $this->assertSame('KODU', $prefill['text']);
        $this->assertSame('serif', $prefill['font']);
        $this->assertSame('white', $prefill['colorMatch']);
    }
}
