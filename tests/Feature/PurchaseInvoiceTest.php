<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Support\Stock\BambuInvoice;
use App\Support\Stock\SupplierInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PurchaseInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $name): string
    {
        return file_get_contents(base_path("tests/Fixtures/invoices/{$name}.txt"));
    }

    public function test_bambu_invoice_lines_are_read(): void
    {
        $december = BambuInvoice::parse($this->fixture('bambu_2026_12'));
        $this->assertSame('BBLEU2622GI849258', $december['invoice_number']);
        $this->assertSame('2026-12-11', $december['invoice_date']);
        $this->assertSame(574.13, $december['total']);
        $this->assertCount(12, $december['lines']);
        $this->assertSame(5, $december['skipped']);

        $black = collect($december['lines'])->firstWhere('sku', 'A00-K0');
        $this->assertSame('PLA Basic', $black['product']);
        $this->assertSame('Black', $black['color']);
        $this->assertSame('10101', $black['color_code']);
        $this->assertSame('refill', $black['packaging']);
        $this->assertSame(5, $black['quantity']);
        $this->assertSame(7.566, $black['unit_cost']);

        $gift = collect($december['lines'])->firstWhere('sku', 'G03-D00');
        $this->assertTrue($gift['gift']);
        $this->assertSame('spool', $gift['packaging']);

        // Summad samal real värvinimega, toote nimes läbimõõt
        $november = BambuInvoice::parse($this->fixture('bambu_2026_11'));
        $this->assertSame(['Red', 'Mandarin Orange'], array_column($november['lines'], 'color'));
        $this->assertSame('TPU 75A', $november['lines'][0]['product']);

        $september = BambuInvoice::parse($this->fixture('bambu_2026_09'));
        $this->assertCount(11, $september['lines']);
        $this->assertSame(419.2, round(array_sum(array_column($september['lines'], 'subtotal')), 2));
    }

    public function test_invoice_prices_go_to_matching_products_and_new_products_are_created(): void
    {
        $this->actingAs(User::factory()->create());
        $petg = Material::create(['brand' => 'Bambu', 'type' => 'PETG Basic', 'color_name' => 'Black', 'ean' => '6975337037330']);
        $pla = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA', 'color_name' => 'black']);
        $petg->adjustStock(2);

        $component = Livewire::test('pages::materials.index')
            ->call('importInvoice', $this->fixture('bambu_2026_12'), 'EN807556115817684992.pdf')
            ->assertSee('Bambu Lab arve BBLEU2622GI849258');

        $invoice = PurchaseInvoice::firstOrFail();
        $this->assertSame($petg->id, $invoice->lines->firstWhere('sku', 'G00-K00')->material_id);
        $this->assertSame($pla->id, $invoice->lines->firstWhere('sku', 'A00-K0')->material_id);

        $component->call('applyInvoice', false);

        $this->assertSame('7.12', $petg->fresh()->price_per_kg);
        $this->assertSame('7.57', $pla->fresh()->price_per_kg);
        $this->assertSame('G00-K00', $petg->fresh()->supplier_sku);
        $this->assertSame(2, $petg->fresh()->stock_rolls);

        // Sidumata read said uue toote tootja värvitooniga, laoseis jäi 0
        $jade = Material::where('supplier_sku', 'A00-W1')->firstOrFail();
        $this->assertSame('Bambu Lab PLA Basic Jade White', $jade->name);
        $this->assertSame('#ffffff', $jade->color_hex);
        $this->assertSame(0, $jade->stock_rolls);
        $this->assertTrue($jade->is_draft);
        $this->assertFalse(Material::active()->whereKey($jade->id)->exists());

        // Kingitus hinda ei muuda
        $this->assertNull(Material::where('supplier_sku', 'G03-D00')->firstOrFail()->price_per_kg);

        // Sama arve uuesti: uut ei tule
        $component->call('importInvoice', $this->fixture('bambu_2026_12'), 'uuesti.pdf');
        $this->assertSame(1, PurchaseInvoice::count());
    }

    public function test_receiving_adds_rolls_once_and_price_is_average_of_purchases(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $petg = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'Black']);

        Livewire::test('pages::materials.index')
            ->call('importInvoice', $this->fixture('bambu_2026_12'), 'detsember.pdf')
            ->call('applyInvoice', false);
        $this->assertSame('7.12', $petg->fresh()->price_per_kg);

        $component = Livewire::test('pages::materials.index')
            ->call('importInvoice', $this->fixture('bambu_2026_09'), 'september.pdf')
            ->call('applyInvoice', true);

        $petg->refresh();
        $this->assertSame(12, $petg->stock_rolls);
        // Keskmine: 10 rulli à 7,121 (detsember) ja 12 rulli à 8,0617 (september) → 7,63 €/kg
        $this->assertSame('7.63', $petg->price_per_kg);
        $this->assertSame('Keskmine, 22 rulli', $petg->price_source);
        $this->assertSame('2026-12-11', $petg->price_date->toDateString());

        $september = PurchaseInvoice::where('invoice_number', 'BBLEU2662TT02Q220')->firstOrFail();
        $this->assertNotNull($september->received_at);
        $this->assertSame($user->id, $september->received_by);

        // Teist korda lattu ei võta
        $component->call('applyInvoice', true);
        $this->assertSame(12, $petg->fresh()->stock_rolls);
    }

    public function test_line_can_be_linked_to_another_product(): void
    {
        $this->actingAs(User::factory()->create());
        $scanned = Material::create(['brand' => 'Bambu', 'type' => 'TPU', 'color_name' => 'punane']);

        $component = Livewire::test('pages::materials.index')
            ->call('importInvoice', $this->fixture('bambu_2026_11'), 'november.pdf');

        $line = PurchaseInvoice::firstOrFail()->lines->firstWhere('color', 'Red');
        $this->assertNull($line->material_id);

        $component->set("lineMaterials.{$line->id}", (string) $scanned->id)
            ->call('applyInvoice', false);

        $this->assertSame($scanned->id, $line->fresh()->material_id);
        $this->assertSame('24.03', $scanned->fresh()->price_per_kg);
    }

    public function test_draft_from_invoice_is_confirmed_or_merged(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        // Skannitud tootja nimekirjas puuduva värvinimega: arve ei seo seda ise
        $scanned = Material::create(['brand' => 'Bambu', 'type' => 'TPU 75A', 'color_name' => 'tulipunane', 'ean' => '96385074']);
        $scanned->adjustStock(1);

        $component = Livewire::test('pages::materials.index')
            ->call('importInvoice', $this->fixture('bambu_2026_11'), 'november.pdf')
            ->call('applyInvoice', true)
            ->assertSee('Kinnitamata tooted (2)');

        $red = Material::where('supplier_sku', 'U06-R00')->firstOrFail();
        $orange = Material::where('supplier_sku', 'U06-A00')->firstOrFail();
        $this->assertTrue($red->is_draft);
        $this->assertSame(1, $red->stock_rolls);

        // Punane on tegelikult skannitud toode: ühenda
        $component->set("mergeInto.{$red->id}", (string) $scanned->id)->call('mergeDraft', $red->id);

        $scanned->refresh();
        $this->assertModelMissing($red);
        $this->assertSame(2, $scanned->stock_rolls);
        $this->assertSame('U06-R00', $scanned->supplier_sku);
        $this->assertSame('24.03', $scanned->price_per_kg);
        $this->assertSame($scanned->id, PurchaseInvoice::firstOrFail()->lines->firstWhere('sku', 'U06-R00')->material_id);

        // Oranž kinnitatakse vormist
        $component->call('edit', $orange->id)
            ->assertSet('editingDraft', true)
            ->call('save')
            ->assertHasNoErrors();

        $orange->refresh();
        $this->assertFalse($orange->is_draft);
        $this->assertTrue(Material::active()->whereKey($orange->id)->exists());
        $this->assertSame('Bambu Lab TPU 75A Mandarin Orange', $orange->name);
    }

    public function test_text_that_is_not_an_invoice_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::materials.index')
            ->call('importInvoice', 'Tere, see on lihtsalt tekst.', 'x.pdf')
            ->assertSet('invoiceId', null);

        $this->assertSame(0, PurchaseInvoice::count());
    }

    public function test_creality_invoice_text_from_browser_and_from_other_pdf_reader_give_same_result(): void
    {
        // brauseri pdf.js annab sidekriipsu eraldi tükina („INV  EE  270“), teine lugeja kokku
        $browser = SupplierInvoice::parse(file_get_contents(base_path('tests/Fixtures/invoices/creality_2026_03.txt')));
        $other = SupplierInvoice::parse(file_get_contents(base_path('tests/Fixtures/invoices/creality_2026_03_plumber.txt')));

        $this->assertSame('INV-EE-270', $browser['invoice_number']);
        $this->assertCount(16, $browser['lines']);
        $this->assertSame(
            array_map(fn ($l) => [$l['product'], $l['color'], $l['quantity'], round($l['unit_cost'], 2)], $other['lines']),
            array_map(fn ($l) => [$l['product'], $l['color'], $l['quantity'], round($l['unit_cost'], 2)], $browser['lines']),
        );
    }

    public function test_creality_invoice_is_read_and_prices_go_to_products(): void
    {
        $data = \App\Support\Stock\SupplierInvoice::parse($this->fixture('creality_2026_03'));

        $this->assertSame('Creality', $data['supplier']);
        $this->assertSame('INV-EE-270', $data['invoice_number']);
        $this->assertSame('2026-03-16', $data['invoice_date']);
        $this->assertSame(1930.25, $data['total']);
        $this->assertCount(16, $data['lines']);
        $this->assertSame(1, $data['skipped']); // printer

        // Ridade summa = arve vahesumma ilma printerita (1556,65 − 1087,90)
        $this->assertSame(468.75, round(array_sum(array_column($data['lines'], 'subtotal')), 2));

        $magenta = collect($data['lines'])->firstWhere('color', 'Viva Magenta');
        $this->assertSame('Hyper PLA RFID', $magenta['product']);
        $this->assertSame(13.91, $magenta['unit_cost']);

        $asa = collect($data['lines'])->firstWhere('product', 'HP-ASA');
        $this->assertSame('Black', $asa['color']);
        $this->assertSame(3, $asa['quantity']);
        $this->assertSame('CR-PETG', $data['lines'][11]['product']);
        $this->assertSame('Hyper PLA-CF', $data['lines'][0]['product']);

        // Laos olevad Creality tooted saavad hinna, puuduvad tulevad mustandina
        $this->actingAs(User::factory()->create());
        $brown = Material::create(['brand' => 'Creality', 'type' => 'Hyper PLA RFID', 'color_name' => 'Brown']);
        $brown->adjustStock(1);
        $asaStock = Material::create(['brand' => 'Creality', 'type' => 'HP-ASA', 'color_name' => 'Black']);

        Livewire::test('pages::materials.index')
            ->call('importInvoice', $this->fixture('creality_2026_03'), 'vat_invoice_INVEE270.pdf')
            ->assertSee('Creality arve INV-EE-270')
            ->call('applyInvoice', false);

        $this->assertSame('13.91', $brown->fresh()->price_per_kg);
        $this->assertSame(1, $brown->fresh()->stock_rolls);
        $this->assertSame('18.15', $asaStock->fresh()->price_per_kg);

        $gray = Material::where('brand', 'Creality')->where('type', 'CR-PETG')->where('color_name', 'Gray')->firstOrFail();
        $this->assertTrue($gray->is_draft);
        $this->assertSame(0, $gray->stock_rolls);
    }
}
