<?php
declare(strict_types=1);

const ESTADOS = [
    'recebido' => 'Recebido',
    'aguardando_cliente' => 'Aguardando cliente',
    'em_producao' => 'Em produção',
    'pronto' => 'Pronto',
    'entregue' => 'Entregue',
    'recusado' => 'Recusado',
    'cancelado' => 'Cancelado',
];

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function url(string $route = 'hoje', array $params = []): string
{
    return 'index.php?' . http_build_query(['r' => $route] + $params);
}

function input_string(array $data, string $key, string $default = ''): string
{
    return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : $default;
}

function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function elapsed(string $date): string
{
    $minutes = max(0, (int) floor((time() - strtotime($date)) / 60));
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'min';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    return strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

function icon(string $name): string
{
    $paths = [
        'custos'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h3m4 0h1M8 18h8"/>',
        'painel'=>'<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>',
        'brand' => '<ellipse cx="12" cy="15" rx="9" ry="5"/><path d="M3 15v2c0 4 18 4 18 0v-2M8 7V3m4 4V2m4 5V3"/>',
        'financeiro' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/>',
        'indicadores' => '<path d="M4 3v18h18M8 16v-4M13 16V8M18 16V5"/>',
        'precificacao' => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8M8 11h1m4 0h3M8 15h1m4 0h3M8 18h1m4 0h3"/>',
        'cozinha' => '<path d="M5 11a4 4 0 0 1 0-8 5 5 0 0 1 7 0 5 5 0 0 1 7 8v9H5zM5 16h14"/>',
        'hoje' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18M8 15h2M14 15h2"/>',
        'clientes' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M17 15a5 5 0 0 1 4 5"/>',
        'cardapio' => '<path d="M4 3v7a2 2 0 0 0 4 0V3M6 3v19M18 22V3c-4 3-4 9 0 9"/>',
        'arrow' => '<path d="m9 5 7 7-7 7"/>',
        'logout' => '<path d="M9 4H4v16h5M10 12h11m-4-4 4 4-4 4"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'box' => '<path d="m3 7 9-4 9 4-9 4-9-4v10l9 4 9-4V7M12 11v10"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}
