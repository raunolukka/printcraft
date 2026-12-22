<?php

use App\Models\Material;
use App\Models\Order;
use App\Models\Printer;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Seinatähed: kliendi tekst 3D-prinditud tähtedeks (kahepoolse teibiga seinale).
 * Kuju, eelvaade ja 3MF-fail arvutatakse brauseris (resources/js/wall-letters),
 * siin on ainult valikud ja tellimusele lisamine.
 */
new #[Title('Seinatähed')] class extends Component {
    #[Url(as: 'tellimus')]
    public ?int $order_id = null;

    #[Computed]
    public function config(): array
    {
        $cfg = config('printcraft.wall_letters');
        $priced = Material::query()->whereNotNull('price_per_kg')->get(['id', 'brand', 'type', 'name', 'price_per_kg']);

        return [
            'fonts' => collect($cfg['fonts'])->map(fn ($f) => [
                'label' => $f['label'],
                'group' => $f['group'] ?? 'Muu',
                'url' => asset('fonts/wall-letters/'.$f['file']),
            ])->all(),
            'printers' => Printer::active()->orderBy('name')->get()->map(fn (Printer $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'x' => (int) ($p->build_x ?: 250),
                'y' => (int) ($p->build_y ?: 250),
            ])->values()->all(),
            'materials' => Material::active()
                ->orderByRaw("case when lower(coalesce(type, name)) like '%petg%' then 0 else 1 end")
                ->orderBy('name')->get()
                // Tugimaterjal, PVA ja painduv TPU ei sobi seinatähtedeks
                ->reject(fn (Material $m) => preg_match('/support|pva|tpu/i', $m->type.' '.$m->name) === 1)
                ->map(fn (Material $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'type' => $m->type ?: $m->name,
                    'price' => $m->effectivePricePerKg($priced),
                    'stock' => (int) $m->stock_rolls,
                    'color' => $m->color_hex,
                ])->values()->all(),
            'prices' => collect($cfg['prices'])->map(fn ($p) => (float) $p)->all(),
            'thickness' => (float) $cfg['thickness'],
            'recessDepth' => (float) $cfg['recess_depth'],
            'recessMargin' => (float) $cfg['recess_margin'],
            'fillFactor' => (float) $cfg['fill_factor'],
            'minStroke' => (float) ($cfg['min_stroke'] ?? 0),
            'vatRate' => (float) ($cfg['vat_rate'] ?? 0),
            // Veebivormi päringu valikud (tellimuse lehelt avades)
            'prefill' => $this->prefill(),
        ];
    }

    private function prefill(): ?array
    {
        $wl = $this->order_id ? Order::find($this->order_id)?->wall_letters : null;
        if (! $wl) {
            return null;
        }

        return [
            'text' => (string) ($wl['text'] ?? ''),
            'font' => (string) ($wl['font'] ?? ''),
            'caseMode' => (string) ($wl['case_mode'] ?? 'asis'),
            'height' => (int) ($wl['height'] ?? 150),
            'colorMatch' => config('printcraft.wall_letters.public.colors.'.($wl['color'] ?? '').'.match'),
        ];
    }

    #[Computed]
    public function openOrders()
    {
        return Order::query()->with('customer')->open()
            ->orderByDesc('received_at')->orderByDesc('id')->limit(100)->get();
    }

    /** Tähed tellimuse reaks: 1 komplekt, prinditavaid tükke nii palju kui generaator leidis. */
    public function addToOrder(array $summary): void
    {
        $this->validate(['order_id' => ['required', 'integer', 'exists:orders,id']], attributes: ['order_id' => 'tellimus']);

        $data = validator($summary, [
            'text' => ['required', 'string', 'max:200'],
            'font' => ['required', 'string', 'in:'.implode(',', array_keys(config('printcraft.wall_letters.fonts')))],
            'height' => ['required', 'numeric', 'min:20', 'max:1000'],
            'thickness' => ['required', 'numeric', 'min:2', 'max:50'],
            'letters' => ['required', 'integer', 'min:1', 'max:500'],
            'pieces' => ['required', 'integer', 'min:1', 'max:1000'],
            'grams' => ['required', 'numeric', 'min:0', 'max:100000'],
            'material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'material_cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'price_per_letter' => ['required', 'numeric', 'min:0', 'max:10000'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'recess' => ['boolean'],
            'min_stroke' => ['nullable', 'numeric', 'min:0', 'max:30'],
        ])->validate();

        $order = Order::findOrFail($this->order_id);
        $material = $data['material_id'] ? Material::find($data['material_id']) : null;
        $font = config('printcraft.wall_letters.fonts.'.$data['font'].'.label');
        $total = round($data['letters'] * $data['price_per_letter'], 2);

        $order->items()->create([
            'name' => 'Seinatähed „'.$data['text'].'“',
            'quantity' => 1,
            'parts_per_unit' => (int) $data['pieces'],
            'materials' => collect([
                $material?->name,
                $font,
                rtrim(rtrim(Format::number($data['height'] / 10, 1), '0'), ',').' cm',
            ])->filter()->join(', '),
            'cost' => round((float) ($data['material_cost'] ?? 0), 2),
            'total_price' => $total,
            'grams' => round((float) $data['grams'], 2),
            'calculation' => [
                'wall_letters' => $data,
                'unit_price' => $total,
            ],
            'sort' => (int) $order->items()->max('sort') + 1,
        ]);

        session()->flash('status', 'Seinatähed lisatud tellimusele.');
        $this->redirectRoute('orders.show', $order, navigate: true);
    }
}; ?>

<section class="w-full" x-data="wallLetters(@js($this->config))">
    <style>
        @foreach ($this->config['fonts'] as $key => $font)
            @@font-face { font-family: 'wl-{{ $key }}'; src: url('{{ $font['url'] }}') format('truetype'); font-display: swap; }
        @endforeach
    </style>
    <h1 class="mb-6 font-heading text-2xl font-bold tracking-tight text-black">Seinatähed</h1>

    <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(22rem,0.75fr)]">
        <div class="space-y-6">
            {{-- Eelvaade --}}
            <div class="pc-sheet p-5">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="font-heading text-base font-semibold text-black">Eelvaade</h2>
                    <span class="text-sm tabular-nums text-zinc-700" x-show="result" x-cloak>
                        <span x-text="Math.round(result?.width / 10) / 100"></span> m ×
                        <span x-text="Math.round(result?.height / 10)"></span> cm seinal
                    </span>
                </div>
                <div class="mt-4 flex h-56 items-center justify-center rounded-xl bg-pc-canvas p-4">
                    <div class="h-full w-full" x-html="svg" x-show="svg && !error"></div>
                    <span class="text-sm text-pc-muted" x-show="!svg && !error && !busy">Kirjuta tekst</span>
                    <span class="text-sm text-red-700" x-show="error" x-text="error" x-cloak></span>
                </div>
                <p class="mt-2 h-5 text-xs text-pc-muted">
                    <span x-show="busy" x-cloak>Arvutan tähti…</span>
                    <span x-show="!busy && result?.pieces.some((p) => !p.fits)" x-cloak class="text-red-700"
                          x-text="'Punased tükid ei mahu valitud printeri alusele. ' + (result?.fitPrinters?.length ? 'Mahuvad: ' + result.fitPrinters.join(', ') + '.' : 'Vähenda kõrgust või vali teine kiri.')"></span>
                    <span x-show="!busy && result?.thickened.length && !result?.pieces.some((p) => !p.fits)" x-cloak>Õhukesed jooned paksendatud <span x-text="minStroke"></span> mm-ni: <span x-text="result?.thickened.join(' ')"></span></span>
                    <span x-show="!busy && result?.missing.length" x-cloak class="text-red-700">Selles kirjas puuduvad märgid: <span x-text="result?.missing.join(' ')"></span></span>
                </p>
            </div>

            {{-- Valikud --}}
            <div class="pc-sheet space-y-4 p-5">
                <flux:input x-model="text" label="Tekst" placeholder="nt Kodu, Mari & Jüri" maxlength="200" />

                <label class="block sm:w-1/2">
                    <span class="mb-1.5 block text-sm font-medium text-zinc-800">Tähed</span>
                    <select x-model="caseMode" class="w-full rounded-lg border border-pc-rule bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs">
                        <option value="asis">Nagu kirjutatud</option>
                        <option value="upper">KÕIK SUURED</option>
                        <option value="lower">kõik väikesed</option>
                        <option value="first">Esimene täht suur</option>
                        <option value="title">Iga Sõna Suurega</option>
                    </select>
                </label>

                {{-- Kirjad: iga nupp näitab kliendi teksti selles kirjas --}}
                <div class="space-y-3">
                    <flux:label>Kiri</flux:label>
                    @foreach (collect($this->config['fonts'])->groupBy('group', preserveKeys: true) as $group => $fonts)
                        <div>
                            <p class="mb-1.5 text-xs text-pc-muted">{{ $group }}</p>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                @foreach ($fonts as $key => $font)
                                    <button type="button" x-on:click="font = @js($key)"
                                        class="group flex min-w-0 flex-col items-start rounded-lg border px-3 py-2 text-left transition-colors"
                                        :class="font === @js($key) ? 'border-black bg-white ring-1 ring-black' : 'border-pc-rule bg-white hover:border-zinc-400'">
                                        <span class="w-full truncate text-xl leading-tight text-black" style="font-family: 'wl-{{ $key }}', sans-serif" x-text="previewText"></span>
                                        <span class="mt-0.5 text-xs text-pc-muted">{{ $font['label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="space-y-2">
                    <flux:label>Suurtähe kõrgus</flux:label>
                    <div class="flex flex-wrap gap-2">
                        @foreach (array_keys($this->config['prices']) as $h)
                            <button type="button" x-on:click="height = {{ $h }}"
                                class="rounded-lg border px-3 py-1.5 text-sm tabular-nums transition-colors"
                                :class="Number(height) === {{ $h }} ? 'border-black bg-black text-white' : 'border-pc-rule bg-white text-zinc-700 hover:border-zinc-400'">{{ $h / 10 }} cm</button>
                        @endforeach
                        <input type="number" min="20" max="1000" step="5" x-model.number.debounce.500ms="height"
                            class="w-24 rounded-lg border border-pc-rule px-3 py-1.5 text-sm tabular-nums" aria-label="Oma kõrgus, mm">
                        <span class="self-center text-xs text-pc-muted">mm</span>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input x-model.number.debounce.500ms="thickness" label="Paksus, mm" type="number" step="1" min="3" max="30" />
                    <flux:input x-model.number.debounce.500ms="minStroke" label="Kitsaim joon vähemalt, mm" type="number" step="0.5" min="0" max="20"
                        description="Õhemad kohad paksendatakse, et täht ei murduks. 0 = fondi järgi." />
                    <flux:input x-model.number.debounce.500ms="spacing" label="Lisavahe tähtede vahel, mm" type="number" step="1" min="-20" max="100" />
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-medium text-zinc-800">Printer</span>
                        <select x-model.number="printerId" class="w-full rounded-lg border border-pc-rule bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs">
                            @foreach ($this->config['printers'] as $p)
                                <option value="{{ $p['id'] }}">{{ $p['name'] }} ({{ $p['x'] }}×{{ $p['y'] }})</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" x-model="recess" class="mt-0.5 size-4 rounded border-pc-rule">
                    <span>
                        <span class="font-medium text-zinc-800">Teibi süvend tagaküljel ({{ \App\Support\Format::number($this->config['recessDepth'], 1) }} mm)</span>
                        <span class="block text-pc-muted">Teip jääb tähe alla peitu. Kasuta õhukest kahepoolset teipi, mitte paksu vahtteipi.</span>
                    </span>
                </label>
            </div>
        </div>

        {{-- Kokkuvõte --}}
        <div class="pc-sheet divide-y divide-pc-rule/70 lg:sticky lg:top-6">
            <div class="space-y-4 p-5">
                <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-zinc-800">Materjal</span>
                    <select x-model.number="materialId" class="w-full rounded-lg border border-pc-rule bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs">
                        @foreach ($this->config['materials'] as $m)
                            <option value="{{ $m['id'] }}">{{ $m['name'] }} — {{ $m['price'] === null ? 'hind puudub' : \App\Support\Format::number($m['price']).' €/kg' }}{{ $m['stock'] > 0 ? ', laos '.$m['stock'] : '' }}</option>
                        @endforeach
                    </select>
                </label>

                <dl class="grid grid-cols-2 gap-y-2 text-sm tabular-nums">
                    <dt class="text-zinc-700">Tähti (tühikud tasuta)</dt>
                    <dd class="text-right text-black" x-text="letters"></dd>
                    <dt class="text-zinc-700">Prinditavaid tükke</dt>
                    <dd class="text-right text-black" x-text="result ? result.pieces.length : '–'"></dd>
                    <dt class="text-zinc-700">Plaate</dt>
                    <dd class="text-right text-black" x-text="result ? result.plates : '–'"></dd>
                    <dt class="text-zinc-700">Filament, hinnanguline</dt>
                    <dd class="text-right text-black" x-text="result ? Math.round(result.grams) + ' g' : '–'"></dd>
                    <dt class="text-zinc-700">Materjali kulu</dt>
                    <dd class="text-right text-black" x-text="result?.materialCost != null ? result.materialCost.toFixed(2).replace('.', ',') + ' €' : '–'"></dd>
                </dl>

                <flux:input x-model.number="pricePerLetter" x-on:input="priceTouched = true" label="Hind tähe kohta, €" type="number" step="0.10" min="0" />

                <div class="flex items-baseline justify-between border-t border-pc-rule pt-3">
                    <span class="text-sm text-zinc-700">Kokku</span>
                    <span class="font-heading text-2xl font-bold tabular-nums text-black" x-text="total.toFixed(2).replace('.', ',') + ' €'"></span>
                </div>

                <flux:button variant="primary" icon="arrow-down-tray" class="w-full" x-on:click="download()" x-bind:disabled="!result || busy">Laadi alla 3MF</flux:button>
                <p class="text-xs text-pc-muted">Tähed on alusel esikülg all ja peegelpildis, nii et seinal on kiri õigetpidi. Tugesid pole vaja.</p>
                <flux:button icon="document-arrow-down" class="w-full" x-on:click="downloadTemplate()" x-bind:disabled="!result || busy">Paigaldusšabloon (PDF)</flux:button>
                <p class="text-xs text-pc-muted">Tähtede piirjooned 1:1 A4 lehtedel koos alusjoone ja juhendiga. Pane kliendile pakki: tähed lähevad seinale täpselt nagu eelvaates.</p>
            </div>

            <div class="space-y-3 p-5">
                <h2 class="font-heading text-base font-semibold text-black">Pilt kliendile</h2>
                <p class="text-xs text-pc-muted">Tähed seinal materjali värviga, mõõdud ja hind. Saada Messengeris või Instagramis vastuseks.</p>
                <label class="flex items-center gap-2 text-sm text-zinc-800">
                    <input type="checkbox" x-model="imagePrice" class="size-4 rounded border-pc-rule"> Näita hinda
                </label>
                <label class="flex items-center gap-2 text-sm text-zinc-800" x-show="imagePrice && vatRate > 0">
                    <input type="checkbox" x-model="imageVat" class="size-4 rounded border-pc-rule"> Hind koos käibemaksuga (<span x-text="vatRate"></span> %)
                </label>
                <flux:button icon="photo" class="w-full" x-on:click="downloadImage()" x-bind:disabled="!result || busy">Laadi alla pilt (PNG)</flux:button>
            </div>

            <div class="space-y-3 p-5">
                <h2 class="font-heading text-base font-semibold text-black">Lisa tellimusele</h2>
                <flux:select wire:model="order_id" placeholder="Vali tellimus">
                    @foreach ($this->openOrders as $o)
                        <flux:select.option :value="$o->id">{{ $o->number }}, {{ $o->customer->name }}: {{ \Illuminate\Support\Str::limit($o->title, 40) }}</flux:select.option>
                    @endforeach
                </flux:select>
                @error('order_id') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                <flux:button class="w-full" x-on:click="summary() && $wire.addToOrder(summary())" x-bind:disabled="!result || busy">Lisa tellimusele</flux:button>
            </div>

            <div class="p-5" x-show="result" x-cloak>
                <h2 class="mb-2 font-heading text-base font-semibold text-black">Tükid</h2>
                <ul class="max-h-64 space-y-1 overflow-y-auto text-sm tabular-nums">
                    <template x-for="(p, i) in result?.pieces ?? []" :key="i">
                        <li class="flex justify-between gap-3" :class="p.fits ? 'text-zinc-700' : 'text-red-700'">
                            <span x-text="p.label"></span>
                            <span><span x-text="Math.round(p.w)"></span> × <span x-text="Math.round(p.h)"></span> mm<span x-show="!p.recess" class="text-pc-muted"> · süvendita</span></span>
                        </li>
                    </template>
                </ul>
            </div>
        </div>
    </div>
</section>
