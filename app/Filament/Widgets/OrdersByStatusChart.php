<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Models\Order;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Where the orders of the last 30 days stand (F-109): gold for the ones waiting for the team, greys along the way,
 * green once delivered, red when cancelled.
 */
class OrdersByStatusChart extends ChartWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Commandes par statut';

    public function getDescription(): ?string
    {
        $total = Order::query()->where('created_at', '>=', today()->subDays(29))->count();

        return '30 derniers jours · '.($total > 0 ? $total.' '.($total > 1 ? 'commandes' : 'commande') : 'aucune commande');
    }

    protected ?string $maxHeight = '280px';

    private const COLORS = [
        'recue' => '#c69e3e', 'confirmee' => '#94a3b8', 'en_preparation' => '#64748b', 'expediee' => '#334155',
        'en_livraison' => '#3b5b8f', 'livree' => '#0e7d42', 'annulee' => '#c0362c',
    ];

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::ManageOrders->value);
    }

    protected function getData(): array
    {
        $counts = Order::query()->where('created_at', '>=', today()->subDays(29))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $statuses = collect(OrderStatus::cases())->filter(fn (OrderStatus $status) => ($counts[$status->value] ?? 0) > 0)->values();

        return [
            'datasets' => [[
                'data' => $statuses->map(fn (OrderStatus $status) => (int) $counts[$status->value])->all(),
                'backgroundColor' => $statuses->map(fn (OrderStatus $status) => self::COLORS[$status->value])->all(),
                'borderWidth' => 0,
                'borderRadius' => 8,
                'spacing' => 4,
                'hoverOffset' => 10,
            ]],
            'labels' => $statuses->map(fn (OrderStatus $status) => $status->getLabel())->all(),
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                cutout: '74%',
                radius: '92%',
                animation: { duration: 900, easing: 'easeOutQuart', animateRotate: true },
                layout: { padding: 6 },
                plugins: {
                    kovaCenter: { label: 'commandes' },
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 14, font: { weight: '600' },
                            generateLabels: (chart) => {
                                const data = chart.data.datasets[0].data.map(Number);
                                const total = data.reduce((sum, value) => sum + value, 0) || 1;
                                return chart.data.labels.map((label, index) => ({
                                    text: label + ' · ' + Math.round(data[index] / total * 100) + ' %',
                                    fillStyle: chart.data.datasets[0].backgroundColor[index],
                                    strokeStyle: chart.data.datasets[0].backgroundColor[index],
                                    fontColor: getComputedStyle(chart.canvas).color,
                                    pointStyle: 'circle',
                                    hidden: ! chart.getDataVisibility(index),
                                    index,
                                }));
                            },
                        },
                    },
                    tooltip: {
                        backgroundColor: '#021732', titleColor: '#ffffff', bodyColor: '#e2e8f0', cornerRadius: 12, padding: 12, boxPadding: 6, usePointStyle: true,
                        callbacks: {
                            label: (context) => {
                                const total = context.dataset.data.reduce((sum, value) => sum + Number(value), 0) || 1;
                                return ' ' + context.parsed + ' commande' + (context.parsed > 1 ? 's' : '') + ' · ' + Math.round(context.parsed / total * 100) + ' %';
                            },
                        },
                    },
                },
                scales: { x: { display: false }, y: { display: false } },
            }
        JS);
    }
}
