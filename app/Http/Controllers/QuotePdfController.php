<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Support\Quotes\QuoteBuilder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class QuotePdfController extends Controller
{
    public function __invoke(Quote $quote): Response
    {
        $disk = Storage::disk('local');

        if (! $quote->pdf_path || ! $disk->exists($quote->pdf_path)) {
            // PDF puudub (nt kustutatud): tee uuesti samadest salvestatud ridadest
            $quote->pdf_path = "quotes/{$quote->number}.pdf";
            $disk->put($quote->pdf_path, QuoteBuilder::render($quote));
            $quote->save();
        }

        return response($disk->get($quote->pdf_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$quote->fileName().'"',
        ]);
    }
}
