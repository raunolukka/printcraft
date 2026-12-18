<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Quotes\DeliveryNoteBuilder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saateleht tellimuse kaasa (PDF): saaja, read ja kogused, ilma hindadeta.
 */
class DeliveryNoteController extends Controller
{
    public function __invoke(Order $order): Response
    {
        abort_if($order->items()->doesntExist(), 404, 'Tellimusel pole ühtegi detaili.');

        return response(DeliveryNoteBuilder::render($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.DeliveryNoteBuilder::fileName($order).'"',
        ]);
    }
}
