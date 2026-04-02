<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf;

class InvoiceController extends Controller
{
    public function generate(int $orderId)
    {
        return $this->generateInvoicePdf($orderId);
    }

    private function generateInvoicePdf(int $orderId)
    {
        $order = Order::query()
            ->with([
                'user:id,first_name,last_name,email',
                'shippingAddress:id,first_name,last_name,address,postal_code,city,phone',
                'deliveryMethod:id,name,label',
                'items:id,order_id,product_name,product_brand,unit_price,quantity,subtotal',
            ])
            ->findOrFail($orderId);

        $invoiceNumber = $order->order_number ?: sprintf('EH-%s-%04d', now()->format('Y'), $order->id);
        $statusBadge = $this->statusBadge($order->status);

        $customerName = trim((string) ($order->shippingAddress?->full_name ?: $order->user?->full_name ?: 'Client'));
        $customerAddress = $this->buildCustomerAddress($order);

        $items = $order->items->map(function ($item) {
            return [
                'name' => $item->product_name,
                'brand' => $item->product_brand,
                'quantity' => (int) $item->quantity,
                'unit_price' => $this->formatDA($item->unit_price),
                'amount' => $this->formatDA($item->subtotal),
            ];
        })->values()->all();

        $data = [
            'primaryColor' => '#1a2744',
            'accentColor' => '#e8a020',
            'secondaryColor' => '#f3f4f6',
            'logoBase64' => $this->getLogoAsBase64(),
            'invoiceNumber' => $invoiceNumber,
            'generatedAt' => now()->format('d/m/Y, h:i A'),
            'statusLabel' => $statusBadge['label'],
            'statusBadgeBg' => $statusBadge['bg'],
            'statusBadgeText' => $statusBadge['text'],
            'customer' => [
                'name' => $customerName,
                'email' => $order->user?->email ?: '-',
                'phone' => $order->shippingAddress?->phone ?: '-',
                'address' => $customerAddress,
            ],
            'orderDetails' => [
                'date' => $order->created_at?->format('d/m/Y, h:i A') ?: '-',
                'status' => $statusBadge['label'],
                'payment' => $this->paymentMethodLabel($order->payment_method),
                'delivery' => $order->deliveryMethod?->label ?: 'Non specifiee',
            ],
            'items' => $items,
            'subtotal' => $this->formatDA($order->subtotal),
            'delivery' => (float) $order->delivery_cost === 0.0
                ? 'Gratuite'
                : $this->formatDA($order->delivery_cost),
            'totalTtc' => $this->formatDA($order->total_ttc),
            'legal' => [
                'company' => config('app.name', 'ElectroHome'),
                'nif' => env('COMPANY_NIF', 'NIF: A renseigner'),
                'rib' => env('COMPANY_RIB', 'RIB: A renseigner'),
                'address' => env('COMPANY_ADDRESS', 'Adresse entreprise: A renseigner'),
            ],
        ];

        $pdf = Pdf::loadView('pdf.invoice', $data)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
            ]);

        $safeInvoiceNumber = preg_replace('/[^A-Za-z0-9\-_]/', '-', $invoiceNumber) ?: 'invoice';

        return $pdf->download('facture-' . $safeInvoiceNumber . '.pdf');
    }

    private function getLogoAsBase64(): ?string
    {
        $logoPath = storage_path('app/public/logo.png');

        if (!is_file($logoPath) || !is_readable($logoPath)) {
            return null;
        }

        $logoBinary = file_get_contents($logoPath);

        if ($logoBinary === false) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($logoBinary);
    }

    private function formatDA(float|int|string $amount): string
    {
        $formatted = number_format((float) $amount, 0, ',', ' ');
        $formatted = str_replace(["\xc2\xa0", "\xC2\xA0", chr(160), '&nbsp;'], ' ', $formatted);
        $formatted = preg_replace('/\s+/u', ' ', (string) $formatted) ?? (string) $formatted;

        return trim($formatted) . ' DA';
    }

    private function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'cash_on_delivery' => 'Paiement a la livraison',
            'card' => 'Carte bancaire',
            'bank_transfer' => 'Virement bancaire',
            default => $method ?: '-',
        };
    }

    private function statusBadge(string $status): array
    {
        return match ($status) {
            'returned' => [
                'label' => 'Retournee',
                'bg' => '#fee2e2',
                'text' => '#991b1b',
            ],
            'delivered' => [
                'label' => 'Livree',
                'bg' => '#dcfce7',
                'text' => '#166534',
            ],
            'cancelled' => [
                'label' => 'Annulee',
                'bg' => '#e5e7eb',
                'text' => '#374151',
            ],
            default => [
                'label' => 'En cours',
                'bg' => '#dbeafe',
                'text' => '#1e40af',
            ],
        };
    }

    private function buildCustomerAddress(Order $order): string
    {
        $address = $order->shippingAddress;

        if (!$address) {
            return '-';
        }

        $parts = array_filter([
            $address->address,
            $address->postal_code,
            $address->city,
        ]);

        return implode(', ', $parts);
    }
}
