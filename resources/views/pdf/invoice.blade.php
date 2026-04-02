<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Facture {{ $invoiceNumber }}</title>
    <style>
        @page {
            margin: 15mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            color: #1f2937;
            margin: 0;
            padding: 0 0 56px 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table {
            background-color: #0f1f3d;
            color: #ffffff;
            border-radius: 8px;
            overflow: hidden;
        }

        .header-cell {
            padding: 25px;
            vertical-align: top;
        }

        .header-logo {
            display: block;
            height: 52px;
            width: auto;
            margin-bottom: 8px;
        }

        .brand-name {
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0.8px;
            margin-bottom: 4px;
        }

        .brand-subtitle {
            font-size: 13px;
            color: #dbe3ef;
            line-height: 1.4;
        }

        .invoice-title {
            font-size: 36px;
            font-weight: 700;
            letter-spacing: 3px;
            text-align: right;
            margin-bottom: 6px;
        }

        .invoice-meta {
            font-size: 12px;
            color: #dbe3ef;
            text-align: right;
            line-height: 1.5;
        }

        .header-accent {
            height: 3px;
            background-color: {{ $accentColor }};
            margin: 0 0 16px 0;
        }

        .status-badge {
            display: inline-block;
            margin-top: 10px;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 700;
        }

        .info-grid {
            margin-bottom: 16px;
        }

        .info-card {
            border: 1px solid #e2e8f0;
            border-bottom: 3px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px;
            background-color: #ffffff;
        }

        .card-title {
            font-size: 13px;
            font-weight: 700;
            color: #1a2744;
            margin-bottom: 8px;
        }

        .card-line {
            margin-bottom: 6px;
            line-height: 1.45;
        }

        .line-label {
            color: #1a2744;
            font-weight: 700;
        }

        .line-value {
            color: #4a5568;
        }

        .items-table {
            width: 100%;
            table-layout: fixed;
            border: 1px solid #e2e8f0;
            margin-bottom: 14px;
        }

        .items-table th {
            background-color: #1a2744;
            color: #ffffff;
            padding: 10px;
            border-right: 1px solid #334155;
            text-align: left;
            font-size: 12px;
            font-weight: 700;
        }

        .items-table th:last-child {
            border-right: none;
        }

        .items-table td {
            padding: 9px 10px;
            border-top: 1px solid #e2e8f0;
            overflow-wrap: break-word;
            word-break: break-word;
            color: #1f2937;
        }

        .items-table .col-qty {
            text-align: center;
        }

        .items-table .col-money {
            text-align: right;
            font-weight: 700;
            white-space: nowrap;
        }

        .totals-container {
            margin-top: 6px;
        }

        .totals-table {
            width: 100%;
            border: 1px solid #e2e8f0;
            border-collapse: collapse;
            background-color: #ffffff;
        }

        .totals-table td {
            padding: 10px;
            border-bottom: 1px solid #e2e8f0;
            color: #4a5568;
        }

        .totals-table tr:last-child td {
            border-bottom: none;
        }

        .delivery-free {
            color: #16a34a;
            font-weight: 700;
        }

        .total-row td {
            background-color: #1a2744;
            color: #ffffff;
            font-size: 15px;
            font-weight: 700;
        }

        .total-row .total-value {
            color: {{ $accentColor }};
            text-align: right;
        }

        .footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: 0;
            font-size: 10px;
            color: #6b7280;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
            background-color: #ffffff;
        }

        .page-number:before {
            content: "Page " counter(page) "/" counter(pages);
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td class="header-cell" style="width: 50%;">
                @if (!empty($logoBase64))
                    <img class="header-logo" src="{{ $logoBase64 }}" alt="ElectroHome logo">
                @endif
                <div class="brand-name">ELECTROHOME</div>
                <div class="brand-subtitle">Facture de commande</div>
                <div class="brand-subtitle">Document commercial officiel</div>
            </td>
            <td class="header-cell" style="width: 50%; text-align: right;">
                <div class="invoice-title">FACTURE</div>
                <div class="invoice-meta">
                    No {{ $invoiceNumber }}<br>
                    Genere le {{ $generatedAt }}
                </div>
                <div>
                    <span class="status-badge" style="background-color: {{ $statusBadgeBg }}; color: {{ $statusBadgeText }};">
                        {{ strtoupper($statusLabel) }}
                    </span>
                </div>
            </td>
        </tr>
    </table>

    <div class="header-accent"></div>

    <table class="info-grid">
        <tr>
            <td style="width: 49%; vertical-align: top; padding-right: 1%;">
                <div class="info-card">
                    <div class="card-title">FACTURER A</div>
                    <div class="card-line"><span class="line-label">Client:</span> <span class="line-value">{{ $customer['name'] }}</span></div>
                    <div class="card-line"><span class="line-label">&#128231; Email:</span> <span class="line-value">{{ $customer['email'] }}</span></div>
                    <div class="card-line"><span class="line-label">&#128222; Telephone:</span> <span class="line-value">{{ $customer['phone'] }}</span></div>
                    <div class="card-line"><span class="line-label">&#128205; Adresse:</span> <span class="line-value">{{ $customer['address'] }}</span></div>
                </div>
            </td>
            <td style="width: 49%; vertical-align: top; padding-left: 1%;">
                <div class="info-card">
                    <div class="card-title">DETAILS DE LA COMMANDE</div>
                    <div class="card-line"><span class="line-label">&#128197; Date:</span> <span class="line-value">{{ $orderDetails['date'] }}</span></div>
                    <div class="card-line"><span class="line-label">Statut:</span> <span class="line-value">{{ $orderDetails['status'] }}</span></div>
                    <div class="card-line"><span class="line-label">&#128179; Paiement:</span> <span class="line-value">{{ $orderDetails['payment'] }}</span></div>
                    <div class="card-line"><span class="line-label">&#128666; Livraison:</span> <span class="line-value">{{ $orderDetails['delivery'] }}</span></div>
                </div>
            </td>
        </tr>
    </table>

    <table class="items-table">
        <colgroup>
            <col style="width: 40%;">
            <col style="width: 20%;">
            <col style="width: 10%;">
            <col style="width: 15%;">
            <col style="width: 15%;">
        </colgroup>
        <thead>
            <tr>
                <th>Article</th>
                <th>Marque</th>
                <th style="text-align: center;">Qte</th>
                <th style="text-align: right;">Prix unit.</th>
                <th style="text-align: right;">Montant</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                @php
                    $rowColor = $loop->odd ? '#ffffff' : '#f8fafc';
                    if ($loop->last && count($items) > 1) {
                        $rowColor = '#eef6ff';
                    }
                @endphp
                <tr style="background-color: {{ $rowColor }};">
                    <td>{{ $item['name'] }}</td>
                    <td>{{ $item['brand'] }}</td>
                    <td class="col-qty">{{ $item['quantity'] }}</td>
                    <td class="col-money">{{ $item['unit_price'] }}</td>
                    <td class="col-money">{{ $item['amount'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="padding: 10px; text-align: center; color: #6b7280;">
                        Aucun article trouve pour cette commande.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals-container">
        <tr>
            <td style="width: 55%;"></td>
            <td style="width: 45%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td>Sous-total</td>
                        <td style="text-align: right;">{{ $subtotal }}</td>
                    </tr>
                    <tr>
                        <td>Livraison</td>
                        <td style="text-align: right;" class="{{ $delivery === 'Gratuite' ? 'delivery-free' : '' }}">{{ $delivery }}</td>
                    </tr>
                    <tr class="total-row">
                        <td>Total TTC</td>
                        <td class="total-value">{{ $totalTtc }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">
        <table>
            <tr>
                <td style="width: 80%; text-align: center; line-height: 1.45;">
                    ElectroHome - Votre confort, notre priorite<br>
                    {{ $legal['nif'] }} | {{ $legal['rib'] }} | {{ $legal['address'] }}<br>
                    Document genere automatiquement depuis ElectroHome
                </td>
                <td style="width: 20%; text-align: right; vertical-align: top;">
                    <span class="page-number"></span>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
