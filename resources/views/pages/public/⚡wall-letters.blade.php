<?php

use App\Enums\OrderSource;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Format;
use App\Support\WallLetters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Avalik seinatähtede päring (link Facebookist ja Instagramist).
 * Päring salvestub tellimuste alla staatusega „Päring“, allikas „Koduleht“,
 * ja tellimuse lehelt saab generaatori kohe nende valikutega avada.
 */
new #[Title('Seinatähed sinu tekstiga')] #[Layout('layouts::public')] class extends Component {
    public string $text = '';

    public string $font = 'montserrat';

    public string $case_mode = 'asis';

    public int $height = 150;

    public string $color = 'must';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $note = '';

    /** Lõks robotitele: inimene seda välja ei näe. */
    public string $website = '';

    #[Locked]
    public int $started_at = 0;

    #[Locked]
    public ?string $sent_number = null;

    public function mount(): void
    {
        $this->started_at = now()->timestamp;
        $fonts = config('printcraft.wall_letters.fonts');
        if (! isset($fonts[$this->font])) {
            $this->font = array_key_first($fonts);
        }
    }

    #[Computed]
    public function options(): array
    {
        $cfg = config('printcraft.wall_letters');

        return [
            'fonts' => collect($cfg['fonts'])->map(fn ($f) => [
                'label' => $f['label'],
                'group' => $f['group'] ?? 'Muu',
                'url' => asset('fonts/wall-letters/'.$f['file']),
            ])->all(),
            'prices' => collect($cfg['prices'])->map(fn ($p) => WallLetters::grossPrice((float) $p))->all(),
            'colors' => $cfg['public']['colors'],
            'showPrice' => (bool) ($cfg['public']['show_price'] ?? true),
        ];
    }

    public function submit(): void
    {
        // Robot täitis peidetud välja: näitame tänu, aga midagi ei salvesta
        if ($this->website !== '') {
            $this->sent_number = '—';

            return;
        }

        $key = 'wall-letters:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['text' => 'Liiga palju päringuid. Proovi tunni aja pärast uuesti või kirjuta info@printcraft.ee.']);
        }
        if (now()->timestamp - $this->started_at < 3) {
            throw ValidationException::withMessages(['text' => 'Palun kontrolli andmed üle ja saada uuesti.']);
        }

        $cfg = config('printcraft.wall_letters');
        $data = $this->validate([
            'text' => ['required', 'string', 'max:80'],
            'font' => ['required', Rule::in(array_keys($cfg['fonts']))],
            'case_mode' => ['required', Rule::in(array_keys(WallLetters::CASE_MODES))],
            'height' => ['required', 'integer', Rule::in(array_keys($cfg['prices']))],
            'color' => ['required', Rule::in(array_keys($cfg['public']['colors']))],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:150'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30', 'regex:/^[0-9+\s()-]{5,}$/'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'email.required_without' => 'Lisa e-post või telefon, et saaksime vastata.',
            'phone.required_without' => 'Lisa telefon või e-post, et saaksime vastata.',
        ], [
            'text' => 'tekst', 'name' => 'nimi', 'email' => 'e-post', 'phone' => 'telefon', 'note' => 'märkus',
        ]);

        $final = WallLetters::applyCase($data['text'], $data['case_mode']);
        $letters = WallLetters::letterCount($final);
        if ($letters < 1) {
            throw ValidationException::withMessages(['text' => 'Kirjuta tekst, mida soovid seinale.']);
        }

        RateLimiter::hit($key, 3600);

        $font = $cfg['fonts'][$data['font']]['label'];
        $color = $cfg['public']['colors'][$data['color']]['label'];
        $perLetter = WallLetters::grossPrice((float) $cfg['prices'][$data['height']]);
        $estimate = round($letters * $perLetter, 2);
        $heightCm = rtrim(rtrim(Format::number($data['height'] / 10, 1), '0'), ',');

        $description = collect([
            'Päring veebivormist (seinatähed)',
            'Tekst: '.$final.($final !== trim($data['text']) ? ' (kirjutatud: '.trim($data['text']).')' : ''),
            'Kiri: '.$font,
            'Kõrgus: '.$heightCm.' cm',
            'Värv: '.$color,
            'Tähti: '.$letters.', hinnanguline hind '.Format::eur($estimate).((float) $cfg['vat_rate'] > 0 ? ' km-ga' : ''),
            $data['note'] ? 'Märkus: '.$data['note'] : null,
        ])->filter()->join("\n");

        $order = DB::transaction(function () use ($data, $final, $letters, $estimate, $description) {
            $customer = filled($data['email'])
                ? Customer::where('email', $data['email'])->first()
                : null;
            $customer ??= Customer::create([
                'name' => $data['name'],
                'email' => $data['email'] ?: null,
                'phone' => $data['phone'] ?: null,
                'language' => 'et',
            ]);
            if (blank($customer->phone) && filled($data['phone'])) {
                $customer->update(['phone' => $data['phone']]);
            }

            return Order::createWithNumber([
                'customer_id' => $customer->id,
                'title' => 'Seinatähed „'.mb_strimwidth($final, 0, 60, '…').'“',
                'description' => $description,
                'source' => OrderSource::Website,
                'received_at' => now(),
                'wall_letters' => [
                    'text' => $final,
                    'font' => $data['font'],
                    'case_mode' => 'asis',
                    'height' => $data['height'],
                    'color' => $data['color'],
                    'letters' => $letters,
                    'estimate' => $estimate,
                ],
            ]);
        });

        $notify = $cfg['public']['notify_email'] ?? null;
        if ($notify) {
            try {
                Mail::raw(
                    $description."\n\nKlient: ".$data['name'].' '.($data['email'] ?: '').' '.($data['phone'] ?: '')."\n".route('orders.show', $order),
                    fn ($m) => $m->to($notify)->subject('Uus seinatähtede päring '.$order->number.': '.$final),
                );
            } catch (\Throwable $e) {
                report($e); // päring on salvestatud ka siis, kui kiri ei läinud
            }
        }

        $this->sent_number = $order->number;
    }
}; ?>

@php
    $opt = $this->options;
    $reply = config('printcraft.wall_letters.public.reply_time');
@endphp

<div x-data="wallLettersPublic(@js($opt))">
    <style>
        @foreach ($opt['fonts'] as $key => $font)
            @@font-face { font-family: 'wl-{{ $key }}'; src: url('{{ $font['url'] }}') format('truetype'); font-display: swap; }
        @endforeach
    </style>

    <div class="max-w-2xl">
        <h1 class="font-heading text-3xl font-bold tracking-tight text-black lg:text-4xl">Seinatähed sinu tekstiga</h1>
        <p class="mt-3 text-base leading-relaxed text-zinc-700">
            3D-prinditud tähed, 1 cm paksud. Kinnituvad kahepoolse teibiga, seina puurida pole vaja.
            Pakis on paigaldusšabloon, mille järgi tähed lähevad seinale sirgelt ja õigete vahedega.
        </p>
    </div>

    @if ($sent_number)
        <div class="pc-sheet mt-8 max-w-2xl p-6">
            <h2 class="font-heading text-xl font-semibold text-black">Aitäh, päring on käes!</h2>
            <p class="mt-2 text-zinc-700">Saadame sulle {{ $reply }} pildi, kuidas tähed seinal välja näevad, ja täpse hinna koos saatmisega.</p>
            @if ($sent_number !== '—')
                <p class="mt-2 text-sm text-pc-muted">Päringu number {{ $sent_number }}</p>
            @endif
        </div>
    @else
        <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            {{-- Eelvaade --}}
            <div class="lg:sticky lg:top-6">
                <div x-ref="stage" class="flex h-64 items-center justify-center overflow-hidden rounded-xl px-4 sm:h-80"
                     :style="light ? 'background: linear-gradient(#77808a, #5d656e)' : 'background: linear-gradient(#f2f1ee, #e1dfda)'">
                    <span class="whitespace-nowrap leading-none" :style="letterStyle" x-text="shown"></span>
                </div>
                <div class="mt-3 flex flex-wrap items-baseline justify-between gap-2 text-sm text-zinc-700">
                    <span x-show="widthCm" x-cloak>Laius seinal umbes <span class="font-medium text-black" x-text="widthCm"></span> cm, kõrgus <span class="font-medium text-black" x-text="$wire.height / 10"></span> cm</span>
                    <span class="text-xs text-pc-muted">Eelvaade, värvitoon võib ekraanil erineda</span>
                </div>
                @if ($opt['showPrice'])
                    <div class="pc-sheet mt-4 flex items-baseline justify-between p-4" x-show="letters > 0" x-cloak>
                        <span class="text-sm text-zinc-700"><span x-text="letters"></span> × <span x-text="money(perLetter)"></span></span>
                        <span class="text-right">
                            <span class="block font-heading text-2xl font-bold text-black" x-text="money(total)"></span>
                            <span class="block text-xs text-pc-muted">{{ (float) config('printcraft.wall_letters.vat_rate') > 0 ? 'koos käibemaksuga, ' : '' }}tühikud tasuta, saatmine lisandub</span>
                        </span>
                    </div>
                @endif
            </div>

            {{-- Valikud ja kontakt --}}
            <form wire:submit="submit" class="space-y-6">
                <flux:input wire:model="text" label="Tekst" placeholder="nt Kodu, Mari & Jüri, Kohvik Lumi" maxlength="80" />

                <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-zinc-800">Tähed</span>
                    <select x-model="$wire.case_mode" class="w-full rounded-lg border border-pc-rule bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs sm:w-1/2">
                        @foreach (\App\Support\WallLetters::CASE_MODES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="space-y-3">
                    <flux:label>Kiri</flux:label>
                    @foreach (collect($opt['fonts'])->groupBy('group', preserveKeys: true) as $group => $fonts)
                        <div>
                            <p class="mb-1.5 text-xs text-pc-muted">{{ $group }}</p>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                @foreach ($fonts as $key => $font)
                                    <button type="button" x-on:click="$wire.font = @js($key)"
                                        class="flex min-w-0 flex-col items-start rounded-lg border bg-white px-3 py-2 text-left transition-colors"
                                        :class="$wire.font === @js($key) ? 'border-black ring-1 ring-black' : 'border-pc-rule hover:border-zinc-400'">
                                        <span class="w-full truncate text-xl leading-tight text-black" style="font-family: 'wl-{{ $key }}', sans-serif" x-text="shown"></span>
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
                        @foreach ($opt['prices'] as $h => $price)
                            <button type="button" x-on:click="$wire.height = {{ $h }}"
                                class="rounded-lg border px-3 py-1.5 text-sm tabular-nums transition-colors"
                                :class="Number($wire.height) === {{ $h }} ? 'border-black bg-black text-white' : 'border-pc-rule bg-white text-zinc-700 hover:border-zinc-400'">
                                {{ $h / 10 }} cm
                            </button>
                        @endforeach
                    </div>
                    <p class="text-xs text-pc-muted">Väiketähed on umbes veerandi võrra madalamad. Suurem kui 20 cm? Kirjuta märkusesse.</p>
                </div>

                <div class="space-y-2">
                    <flux:label>Värv</flux:label>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($opt['colors'] as $key => $c)
                            <button type="button" x-on:click="$wire.color = @js($key)"
                                class="flex items-center gap-2 rounded-lg border bg-white px-3 py-1.5 text-sm transition-colors"
                                :class="$wire.color === @js($key) ? 'border-black ring-1 ring-black' : 'border-pc-rule hover:border-zinc-400'">
                                <span class="size-4 rounded-full border border-black/15" style="background: {{ $c['hex'] }}"></span>{{ $c['label'] }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="pc-sheet space-y-4 p-5">
                    <h2 class="font-heading text-base font-semibold text-black">Kuhu vastame?</h2>
                    <flux:input wire:model="name" label="Nimi" autocomplete="name" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="email" type="email" label="E-post" autocomplete="email" />
                        <flux:input wire:model="phone" type="tel" label="Telefon" autocomplete="tel" />
                    </div>
                    <flux:textarea wire:model="note" label="Märkus (valikuline)" rows="3" placeholder="nt kuhu tähed lähevad, soovitud tähtaeg, muu värv" />
                    <div class="hidden" aria-hidden="true">
                        <label>Koduleht <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
                    </div>
                    @error('text') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <flux:button type="submit" variant="primary" class="w-full">Saada päring</flux:button>
                    <p class="text-xs text-pc-muted">Päring ei ole veel tellimus. Saadame {{ $reply }} pildi ja täpse hinna, tellimus kinnitub alles sinu nõusolekul. Kasutame sinu andmeid ainult sellele päringule vastamiseks.</p>
                </div>
            </form>
        </div>
    @endif
</div>
