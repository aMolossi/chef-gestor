<?php
declare(strict_types=1);

function delivery_fee(?int $meters): ?int
{
    if ($meters === null || $meters < 0 || $meters > 16000) {
        return null;
    }
    return $meters <= 5000 ? 0 : ($meters <= 10000 ? 500 : 1000);
}

function delivery_quote(PDO $db, string $type, string $neighborhood, string $address): array
{
    if ($type === 'retirada') {
        return ['metros' => null, 'taxa' => 0];
    }
    if ($type !== 'entrega' || $address === '' || $neighborhood === '') {
        throw new DomainException('Informe o bairro e o endereço para entrega.');
    }
    $query = $db->prepare('SELECT * FROM bairros_entrega WHERE nome = ?');
    $query->execute([$neighborhood]);
    $area = $query->fetch();
    $meters = $area && $area['distancia_metros'] !== null ? (int) $area['distancia_metros'] : null;
    return ['metros' => $meters, 'taxa' => delivery_fee($meters)];
}
