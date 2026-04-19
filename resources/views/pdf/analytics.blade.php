<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport analytics {{ $periodLabel }}</title>
    <style>
        @page { margin: 14mm; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #1f2937;
            margin: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .header-table {
            background-color: {{ $primaryColor }};
            color: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 12px;
        }
        .header-cell { padding: 20px; vertical-align: top; }
        .header-logo {
            display: block;
            height: 46px;
            width: auto;
            margin-bottom: 8px;
        }
        .report-title {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: 1px;
            text-align: right;
        }
        .report-subtitle {
            text-align: right;
            color: #dbe3ef;
            line-height: 1.5;
        }
        .section { margin-top: 16px; }
        .section-title {
            font-size: 13px;
            font-weight: 700;
            color: {{ $primaryColor }};
            margin-bottom: 8px;
            padding-bottom: 6px;
            border-bottom: 2px solid #e5e7eb;
        }
        .kpi-table td {
            width: 33.33%;
            padding: 6px;
            vertical-align: top;
        }
        .kpi-card {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px;
            background: #ffffff;
            min-height: 70px;
        }
        .kpi-label {
            font-size: 10px;
            color: #6b7280;
            margin-bottom: 6px;
        }
        .kpi-value {
            font-size: 16px;
            font-weight: 700;
            color: #111827;
        }
        .kpi-change {
            margin-top: 5px;
            font-size: 10px;
            font-weight: 700;
        }
        .positive { color: #15803d; }
        .negative { color: #b91c1c; }
        .summary-grid td {
            width: 50%;
            vertical-align: top;
            padding: 6px;
        }
        .summary-card {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 12px;
            min-height: 120px;
        }
        .summary-stat {
            margin-top: 8px;
        }
        .summary-stat:first-child {
            margin-top: 0;
        }
        .summary-stat-row {
            font-size: 10px;
            margin-bottom: 4px;
        }
        .summary-stat-label {
            color: #6b7280;
        }
        .summary-stat-value {
            float: right;
            font-weight: 700;
            color: #111827;
        }
        .summary-chip-table {
            margin-top: 8px;
        }
        .summary-chip-table td {
            width: 50%;
            padding: 4px;
            vertical-align: top;
        }
        .summary-chip {
            border-radius: 8px;
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            padding: 8px;
        }
        .summary-chip-label {
            display: block;
            font-size: 9px;
            color: #6b7280;
            margin-bottom: 4px;
        }
        .summary-chip-value {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #111827;
        }
        .summary-chip-change {
            display: block;
            font-size: 9px;
            margin-top: 4px;
            font-weight: 700;
        }
        .visual-grid td {
            width: 50%;
            vertical-align: top;
            padding: 6px;
        }
        .visual-card {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 12px;
            min-height: 150px;
        }
        .visual-subnote {
            font-size: 9px;
            color: #6b7280;
            margin-top: 4px;
        }
        .visual-title {
            font-size: 11px;
            font-weight: 700;
            color: {{ $primaryColor }};
            margin-bottom: 8px;
        }
        .visual-note {
            font-size: 9px;
            color: #6b7280;
            margin-bottom: 8px;
        }
        .visual-row {
            margin-top: 8px;
        }
        .visual-row:first-child {
            margin-top: 0;
        }
        .visual-row-label {
            font-size: 10px;
            color: #374151;
        }
        .visual-row-value {
            float: right;
            font-size: 10px;
            font-weight: 700;
            color: #111827;
        }
        .weekly-chart {
            table-layout: fixed;
            margin-top: 6px;
        }
        .weekly-chart td {
            width: 14.28%;
            text-align: center;
            vertical-align: bottom;
            padding: 0 3px;
        }
        .weekly-chart-value {
            font-size: 9px;
            color: #374151;
            margin-bottom: 3px;
        }
        .weekly-chart-track {
            height: 92px;
            background: #f3f4f6;
            border-radius: 8px 8px 0 0;
            position: relative;
        }
        .weekly-chart-fill {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            background: {{ $accentColor }};
            border-radius: 8px 8px 0 0;
        }
        .weekly-chart-label {
            font-size: 9px;
            color: #6b7280;
            margin-top: 4px;
        }
        .list-table {
            border: 1px solid #e5e7eb;
            margin-top: 8px;
        }
        .list-table th {
            background: {{ $primaryColor }};
            color: #ffffff;
            padding: 8px;
            font-size: 10px;
            text-align: left;
        }
        .list-table td {
            padding: 8px;
            border-top: 1px solid #e5e7eb;
            vertical-align: top;
        }
        .money { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .small { font-size: 10px; }
        .bar-track {
            height: 8px;
            border-radius: 999px;
            background: #e5e7eb;
            overflow: hidden;
            margin-top: 4px;
        }
        .bar-fill {
            height: 8px;
            background: {{ $accentColor }};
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
                <div style="font-size: 18px; font-weight: 700; letter-spacing: 0.8px;">ELECTROHOME</div>
                <div style="margin-top: 4px; color: #dbe3ef;">Rapport analytics admin</div>
            </td>
            <td class="header-cell" style="width: 50%;">
                <div class="report-title">ANALYTICS</div>
                <div class="report-subtitle">
                    Periode: {{ $periodLabel }}<br>
                    Genere le {{ $generatedAt }}
                </div>
            </td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">KPI de la periode</div>
        <table class="kpi-table">
            <tr>
                <td>
                    <div class="kpi-card">
                        <div class="kpi-label">Chiffre d'affaires</div>
                        <div class="kpi-value">{{ number_format($analytics['kpis']['revenue']['value'], 0, ',', ' ') }} DA</div>
                        <div class="kpi-change {{ $analytics['kpis']['revenue']['change'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $analytics['kpis']['revenue']['change'] >= 0 ? '+' : '' }}{{ number_format($analytics['kpis']['revenue']['change'], 1, ',', ' ') }}%
                        </div>
                    </div>
                </td>
                <td>
                    <div class="kpi-card">
                        <div class="kpi-label">Commandes</div>
                        <div class="kpi-value">{{ number_format($analytics['kpis']['orders']['value'], 0, ',', ' ') }}</div>
                        <div class="kpi-change {{ $analytics['kpis']['orders']['change'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $analytics['kpis']['orders']['change'] >= 0 ? '+' : '' }}{{ number_format($analytics['kpis']['orders']['change'], 1, ',', ' ') }}%
                        </div>
                    </div>
                </td>
                <td>
                    <div class="kpi-card">
                        <div class="kpi-label">Articles vendus</div>
                        <div class="kpi-value">{{ number_format($analytics['kpis']['itemsSold']['value'], 0, ',', ' ') }}</div>
                        <div class="kpi-change {{ $analytics['kpis']['itemsSold']['change'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $analytics['kpis']['itemsSold']['change'] >= 0 ? '+' : '' }}{{ number_format($analytics['kpis']['itemsSold']['change'], 1, ',', ' ') }}%
                        </div>
                    </div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="kpi-card">
                        <div class="kpi-label">Clients actifs</div>
                        <div class="kpi-value">{{ number_format($analytics['kpis']['activeCustomers']['value'], 0, ',', ' ') }}</div>
                        <div class="kpi-change {{ $analytics['kpis']['activeCustomers']['change'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $analytics['kpis']['activeCustomers']['change'] >= 0 ? '+' : '' }}{{ number_format($analytics['kpis']['activeCustomers']['change'], 1, ',', ' ') }}%
                        </div>
                    </div>
                </td>
                <td>
                    <div class="kpi-card">
                        <div class="kpi-label">Panier moyen</div>
                        <div class="kpi-value">{{ number_format($analytics['kpis']['averageOrderValue']['value'], 0, ',', ' ') }} DA</div>
                        <div class="kpi-change {{ $analytics['kpis']['averageOrderValue']['change'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $analytics['kpis']['averageOrderValue']['change'] >= 0 ? '+' : '' }}{{ number_format($analytics['kpis']['averageOrderValue']['change'], 1, ',', ' ') }}%
                        </div>
                    </div>
                </td>
                <td>
                    <div class="kpi-card">
                        <div class="kpi-label">Nouveaux clients</div>
                        <div class="kpi-value">{{ number_format($analytics['kpis']['newClients']['value'], 0, ',', ' ') }}</div>
                        <div class="kpi-change {{ $analytics['kpis']['newClients']['change'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $analytics['kpis']['newClients']['change'] >= 0 ? '+' : '' }}{{ number_format($analytics['kpis']['newClients']['change'], 1, ',', ' ') }}%
                        </div>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Vue d'ensemble boutique</div>
        @php($vigilanceItems = [
            ['label' => 'Avis en attente', 'value' => (int) $dashboard['highlights']['pendingReviews'], 'color' => '#f59e0b'],
            ['label' => 'Produits en stock faible', 'value' => (int) $dashboard['highlights']['lowStockProducts'], 'color' => '#ef4444'],
            ['label' => 'Retours ouverts', 'value' => (int) $dashboard['kpis']['openReturns']['value'], 'color' => '#8b5cf6'],
            ['label' => 'Articles publies', 'value' => (int) $dashboard['highlights']['publishedPosts'], 'color' => '#06b6d4'],
        ])
        @php($vigilanceMax = max(1, max(array_column($vigilanceItems, 'value'))))
        <table class="summary-grid">
            <tr>
                <td>
                    <div class="summary-card">
                        <div style="font-weight: 700; margin-bottom: 8px; color: {{ $primaryColor }};">Points de vigilance</div>
                        @foreach ($vigilanceItems as $item)
                            @php($ratio = $item['value'] > 0 ? max(10, round(($item['value'] / $vigilanceMax) * 100, 1)) : 0)
                            <div class="summary-stat">
                                <div class="summary-stat-row">
                                    <span class="summary-stat-label">{{ $item['label'] }}</span>
                                    <span class="summary-stat-value">{{ number_format($item['value'], 0, ',', ' ') }}</span>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ $ratio }}%; background-color: {{ $item['color'] }};"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </td>
                <td>
                    <div class="summary-card">
                        <div style="font-weight: 700; margin-bottom: 8px; color: {{ $primaryColor }};">Activation commerciale</div>
                        <table class="summary-chip-table">
                            <tr>
                                <td>
                                    <div class="summary-chip">
                                        <span class="summary-chip-label">Promotions actives</span>
                                        <span class="summary-chip-value">{{ number_format($dashboard['highlights']['activePromotions'], 0, ',', ' ') }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="summary-chip">
                                        <span class="summary-chip-label">Clients actifs 30j</span>
                                        <span class="summary-chip-value">{{ number_format($dashboard['kpis']['activeCustomers']['value'], 0, ',', ' ') }}</span>
                                        <span class="summary-chip-change {{ $dashboard['kpis']['activeCustomers']['change'] >= 0 ? 'positive' : 'negative' }}">
                                            {{ $dashboard['kpis']['activeCustomers']['change'] >= 0 ? '+' : '' }}{{ number_format($dashboard['kpis']['activeCustomers']['change'], 1, ',', ' ') }}%
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="summary-chip">
                                        <span class="summary-chip-label">Commandes 30j</span>
                                        <span class="summary-chip-value">{{ number_format($dashboard['kpis']['orders']['value'], 0, ',', ' ') }}</span>
                                        <span class="summary-chip-change {{ $dashboard['kpis']['orders']['change'] >= 0 ? 'positive' : 'negative' }}">
                                            {{ $dashboard['kpis']['orders']['change'] >= 0 ? '+' : '' }}{{ number_format($dashboard['kpis']['orders']['change'], 1, ',', ' ') }}%
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="summary-chip">
                                        <span class="summary-chip-label">CA 30j</span>
                                        <span class="summary-chip-value">{{ number_format($dashboard['kpis']['revenue']['value'], 0, ',', ' ') }} DA</span>
                                        <span class="summary-chip-change {{ $dashboard['kpis']['revenue']['change'] >= 0 ? 'positive' : 'negative' }}">
                                            {{ $dashboard['kpis']['revenue']['change'] >= 0 ? '+' : '' }}{{ number_format($dashboard['kpis']['revenue']['change'], 1, ',', ' ') }}%
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Synthese visuelle</div>
        @php($palette = ['#ff6b35', '#3b82f6', '#10b981', '#8b5cf6', '#f59e0b', '#6b7280'])
        @php($paymentTotal = max(1, (int) collect($analytics['paymentMethods'])->sum('value')))
        @php($weeklyMax = max(1, (int) collect($dashboard['weeklyOrders'])->max('orders')))
        <table class="visual-grid">
            <tr>
                <td>
                    <div class="visual-card">
                        <div class="visual-title">Categories dominantes</div>
                        <div class="visual-note">Poids du chiffre d'affaires sur la periode.</div>
                        @foreach (array_slice($dashboard['categoryShare'], 0, 4) as $index => $category)
                            <div class="visual-row">
                                <div class="visual-row-label">
                                    {{ $category['name'] }}
                                    <span class="visual-row-value">{{ number_format($category['share'], 1, ',', ' ') }}%</span>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ max(6, round($category['share'], 1)) }}%; background-color: {{ $palette[$index % count($palette)] }};"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </td>
                <td>
                    <div class="visual-card">
                        <div class="visual-title">Commandes sur 7 jours</div>
                        <div class="visual-note">Mini histogramme du volume journalier.</div>
                        <table class="weekly-chart">
                            <tr>
                                @foreach ($dashboard['weeklyOrders'] as $point)
                                    @php($height = $point['orders'] > 0 ? max(10, (int) round(($point['orders'] / $weeklyMax) * 92)) : 0)
                                    <td>
                                        <div class="weekly-chart-value">{{ number_format($point['orders'], 0, ',', ' ') }}</div>
                                        <div class="weekly-chart-track">
                                            <div class="weekly-chart-fill" style="height: {{ $height }}px;"></div>
                                        </div>
                                        <div class="weekly-chart-label">{{ $point['label'] }}</div>
                                    </td>
                                @endforeach
                            </tr>
                        </table>
                    </div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="visual-card">
                        <div class="visual-title">Repartition des paiements</div>
                        <div class="visual-note">Part de chaque mode de paiement sur la periode.</div>
                        @foreach (array_slice($analytics['paymentMethods'], 0, 4) as $index => $method)
                            @php($methodPct = round(($method['value'] / $paymentTotal) * 100, 1))
                            @php($methodLabel = match($method['name']) {
                                'cash_on_delivery' => 'Paiement a la livraison',
                                'bank_transfer' => 'Virement bancaire',
                                'card' => 'Carte bancaire',
                                'non_renseigne' => 'Non renseigne',
                                default => ucwords(str_replace('_', ' ', $method['name'])),
                            })
                            <div class="visual-row">
                                <div class="visual-row-label">
                                    {{ $methodLabel }}
                                    <span class="visual-row-value">{{ number_format($methodPct, 1, ',', ' ') }}%</span>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ max(6, $methodPct) }}%; background-color: {{ $palette[$index % count($palette)] }};"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </td>
                <td>
                    <div class="visual-card">
                        <div class="visual-title">Villes les plus actives</div>
                        <div class="visual-note">Repartition geographique des commandes.</div>
                        @foreach (array_slice($analytics['topCities'], 0, 4) as $index => $city)
                            <div class="visual-row">
                                <div class="visual-row-label">
                                    {{ $city['city'] }}
                                    <span class="visual-row-value">{{ number_format($city['pct'], 1, ',', ' ') }}%</span>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ max(6, $city['pct']) }}%; background-color: {{ $palette[$index % count($palette)] }};"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Dynamiques de la periode</div>
        @php($periodRevenueMax = max(1, (float) collect($analytics['periodRevenueTrend'])->max('revenue')))
        @php($periodOrdersMax = max(1, (int) collect($analytics['periodRevenueTrend'])->max('orders')))
        @php($newCustomersMax = max(1, (int) collect($analytics['newCustomersTrend'])->max('customers')))
        <table class="visual-grid">
            <tr>
                <td>
                    <div class="visual-card">
                        <div class="visual-title">Revenus de la periode</div>
                        <div class="visual-note">Repartition du chiffre d'affaires et du volume de commandes sur {{ strtolower($periodLabel) }}.</div>
                        @foreach ($analytics['periodRevenueTrend'] as $point)
                            @php($revenueRatio = $point['revenue'] > 0 ? max(6, round(($point['revenue'] / $periodRevenueMax) * 100, 1)) : 0)
                            @php($ordersRatio = $point['orders'] > 0 ? max(6, round(($point['orders'] / $periodOrdersMax) * 100, 1)) : 0)
                            <div class="visual-row">
                                <div class="visual-row-label">
                                    {{ $point['label'] }}
                                    <span class="visual-row-value">{{ number_format($point['revenue'], 0, ',', ' ') }} DA</span>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ $revenueRatio }}%; background-color: {{ $accentColor }};"></div>
                                </div>
                                <div class="visual-subnote">{{ number_format($point['orders'], 0, ',', ' ') }} commandes sur ce segment</div>
                                <div class="bar-track" style="height: 6px; margin-top: 3px;">
                                    <div class="bar-fill" style="width: {{ $ordersRatio }}%; height: 6px; background-color: #3b82f6;"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </td>
                <td>
                    <div class="visual-card">
                        <div class="visual-title">Acquisition de nouveaux clients</div>
                        <div class="visual-note">Volume des nouveaux comptes crees sur la meme segmentation temporelle.</div>
                        @foreach ($analytics['newCustomersTrend'] as $point)
                            @php($customersRatio = $point['customers'] > 0 ? max(6, round(($point['customers'] / $newCustomersMax) * 100, 1)) : 0)
                            <div class="visual-row">
                                <div class="visual-row-label">
                                    {{ $point['label'] }}
                                    <span class="visual-row-value">{{ number_format($point['customers'], 0, ',', ' ') }} clients</span>
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ $customersRatio }}%; background-color: #10b981;"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Entonnoir des commandes</div>
        <table class="list-table">
            <thead>
                <tr>
                    <th>Etape</th>
                    <th class="center">Volume</th>
                    <th class="center">Ratio</th>
                </tr>
            </thead>
            <tbody>
                @php($funnelBase = max(1, $analytics['funnel'][0]['value'] ?? 1))
                @foreach ($analytics['funnel'] as $step)
                    @php($ratio = round(($step['value'] / $funnelBase) * 100, 1))
                    <tr>
                        <td>{{ $step['stage'] }}</td>
                        <td class="center">{{ number_format($step['value'], 0, ',', ' ') }}</td>
                        <td>
                            <div class="small">{{ number_format($ratio, 1, ',', ' ') }}%</div>
                            <div class="bar-track"><div class="bar-fill" style="width: {{ $ratio }}%;"></div></div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">CA par categorie</div>
        <table class="list-table">
            <thead>
                <tr>
                    <th>Categorie</th>
                    <th class="money">CA</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analytics['categoryRevenue'] as $category)
                    <tr>
                        <td>{{ $category['name'] }}</td>
                        <td class="money">{{ number_format($category['revenue'], 0, ',', ' ') }} DA</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Modes de paiement</div>
        <table class="list-table">
            <thead>
                <tr>
                    <th>Mode</th>
                    <th class="center">Commandes</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analytics['paymentMethods'] as $method)
                    @php($paymentLabel = match($method['name']) {
                        'cash_on_delivery' => 'Paiement a la livraison',
                        'bank_transfer' => 'Virement bancaire',
                        'card' => 'Carte bancaire',
                        'non_renseigne' => 'Non renseigne',
                        default => ucwords(str_replace('_', ' ', $method['name'])),
                    })
                    <tr>
                        <td>{{ $paymentLabel }}</td>
                        <td class="center">{{ number_format($method['value'], 0, ',', ' ') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Top produits</div>
        <table class="list-table">
            <thead>
                <tr>
                    <th>Produit</th>
                    <th class="center">Ventes</th>
                    <th class="money">CA</th>
                    <th class="center">Tendance</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analytics['topProducts'] as $product)
                    <tr>
                        <td>{{ $product['name'] }}</td>
                        <td class="center">{{ number_format($product['sold'], 0, ',', ' ') }}</td>
                        <td class="money">{{ number_format($product['revenue'], 0, ',', ' ') }} DA</td>
                        <td class="center {{ $product['trend'] >= 0 ? 'positive' : 'negative' }}">
                            {{ $product['trend'] >= 0 ? '+' : '' }}{{ number_format($product['trend'], 1, ',', ' ') }}%
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Top villes</div>
        <table class="list-table">
            <thead>
                <tr>
                    <th>Ville</th>
                    <th class="center">Commandes</th>
                    <th class="center">Part</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analytics['topCities'] as $city)
                    <tr>
                        <td>{{ $city['city'] }}</td>
                        <td class="center">{{ number_format($city['orders'], 0, ',', ' ') }}</td>
                        <td>
                            <div class="small">{{ number_format($city['pct'], 1, ',', ' ') }}%</div>
                            <div class="bar-track"><div class="bar-fill" style="width: {{ $city['pct'] }}%;"></div></div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Evolution mensuelle</div>
        <table class="list-table">
            <thead>
                <tr>
                    <th>Mois</th>
                    <th class="center">Commandes</th>
                    <th class="money">CA</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analytics['monthlyTrend'] as $month)
                    <tr>
                        <td>{{ $month['label'] }}</td>
                        <td class="center">{{ number_format($month['orders'], 0, ',', ' ') }}</td>
                        <td class="money">{{ number_format($month['revenue'], 0, ',', ' ') }} DA</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</body>
</html>