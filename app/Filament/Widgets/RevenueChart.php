<?php

namespace App\Filament\Widgets;

use App\Enums\Permission;
use App\Services\Orders\SalesFigures;
use App\Support\Money;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/**
 * Revenue per day over 7, 30 or 90 days (F-109), in the logo's green, amounts in FCFA.
 */
class RevenueChart extends ChartWidget
{
    protected static ?int $sort = 0;

    protected ?string $heading = 'Chiffre d’affaires';

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 2];

    protected ?string $maxHeight = '280px';

    public ?string $filter = '30';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::ManageOrders->value);
    }

    public function getDescription(): ?string
    {
        $days = app(SalesFigures::class)->daily((int) $this->filter);

        return Money::format($days->sum('revenue')).' · '.$days->sum('orders').' commandes';
    }

    protected function getFilters(): ?array
    {
        return ['7' => '7 derniers jours', '30' => '30 derniers jours', '90' => '90 derniers jours'];
    }

    protected function getData(): array
    {
        $days = app(SalesFigures::class)->daily((int) $this->filter);

        // The revenue as a thick curve over a light area; the number of orders as rounded bars behind it.
        return [
            'datasets' => [
                [
                    'type' => 'line',
                    'label' => 'Chiffre d’affaires',
                    'data' => $days->pluck('revenue')->values()->all(),
                    'yAxisID' => 'y',
                    'order' => 1,
                    'borderColor' => '#ff6a1a',
                    'backgroundColor' => 'rgba(255, 106, 26, 0.10)',
                    'pointBackgroundColor' => '#ff6a1a',
                    'pointBorderColor' => '#ffffff',
                    'pointBorderWidth' => 3,
                    'pointRadius' => 0,
                    'pointHoverRadius' => 7,
                    'fill' => 'origin',
                    'tension' => 0.4,
                    'cubicInterpolationMode' => 'monotone',
                    'borderWidth' => 3,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Commandes',
                    'data' => $days->pluck('orders')->values()->all(),
                    'yAxisID' => 'orders',
                    'order' => 2,
                    'backgroundColor' => 'rgba(100, 116, 139, 0.22)',
                    'hoverBackgroundColor' => 'rgba(100, 116, 139, 0.4)',
                    'borderRadius' => 6,
                    'borderColor' => 'transparent',
                    'borderWidth' => 0,
                    'borderSkipped' => false,
                    'barPercentage' => 0.6,
                    'categoryPercentage' => 0.8,
                ],
            ],
            'labels' => $days->keys()->map(fn (string $day) => Carbon::parse($day)->translatedFormat('j M'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                animation: { duration: 900, easing: 'easeOutQuart' },
                interaction: { mode: 'index', intersect: false },
                layout: { padding: { top: 8 } },
                plugins: {
                    legend: { display: true, position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 16, font: { weight: '600' } } },
                    kovaCrosshair: { enabled: true },
                    tooltip: {
                        backgroundColor: '#021732', titleColor: '#ffffff', bodyColor: '#e2e8f0', borderColor: 'rgba(255,255,255,.08)', borderWidth: 1,
                        cornerRadius: 12, padding: 12, boxPadding: 6, usePointStyle: true, titleFont: { weight: '700', size: 13 }, bodyFont: { size: 12 },
                        callbacks: {
                            label: (context) => context.dataset.yAxisID === 'orders'
                                ? ' ' + context.parsed.y + ' commande' + (context.parsed.y > 1 ? 's' : '')
                                : ' ' + new Intl.NumberFormat('fr-FR').format(context.parsed.y) + ' FCFA',
                        },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true, suggestedMax: 10000,
                        grid: { color: 'rgba(148,163,184,.18)', drawTicks: false },
                        border: { display: false, dash: [4, 4] },
                        ticks: { padding: 10, precision: 0, callback: (value) => new Intl.NumberFormat('fr-FR', { notation: 'compact' }).format(value) },
                    },
                    orders: { position: 'right', beginAtZero: true, display: false, grace: '60%' },
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 18, padding: 8 } },
                },
            }
        JS);
    }
}
