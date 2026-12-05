<?php
declare(strict_types=1);

function dish_fields(array $input): array
{
    $name=input_string($input,'nome');
    $composition=input_string($input,'composicao');
    if ($name==='' || strlen($name)>90 || $composition==='' || strlen($composition)>1200) {
        throw new DomainException('Informe nome de até 90 caracteres e composição de até 1.200 caracteres.');
    }
    return [$name,$composition];
}

function save_dish(PDO $db, array $input): int
{
    [$name,$composition]=dish_fields($input);
    $id=(int)($input['id']??0);
    $db->beginTransaction();
    try {
        if ($id) {
            $query=$db->prepare('UPDATE pratos SET nome=?,composicao=?,versao=versao+1 WHERE id=? AND versao=? AND ativo=1');
            $query->execute([$name,$composition,$id,(int)($input['versao']??0)]);
            if (!$query->rowCount()) throw new DomainException('O prato mudou. Atualize a página antes de editar.');
            $db->prepare('UPDATE produtos SET nome=CONCAT(?," · ",tamanho) WHERE prato_id=?')->execute([$name,$id]);
        } else {
            $db->prepare('INSERT INTO pratos (nome,composicao,criado_em) VALUES (?,?,?)')->execute([$name,$composition,date('Y-m-d H:i:s')]);
            $id=(int)$db->lastInsertId();

            foreach (['P','M','G'] as $size) {
                $query=$db->prepare('SELECT custo_centavos,preco_centavos,margem_bp FROM produtos WHERE categoria="marmita" AND tamanho=? AND prato_id IS NULL ORDER BY id LIMIT 1');
                $query->execute([$size]);
                $base=$query->fetch();
                if (!$base) throw new DomainException('Cadastre os preços-base P, M e G antes de adicionar pratos.');
                $db->prepare('INSERT INTO produtos (sku,nome,categoria,tamanho,custo_centavos,preco_centavos,controla_estoque,prato_id,margem_bp,referencia_custo) VALUES (?,?,"marmita",?,?,?,0,?,?,"Preço-base por tamanho; revise custo e preço do prato")')
                    ->execute(['PRATO-'.$id.'-'.$size,$name.' · '.$size,$size,$base['custo_centavos'],$base['preco_centavos'],$id,$base['margem_bp']]);
            }
        }
        $db->commit();
        return $id;
    } catch(Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function publish_menu(PDO $db, array $input): void
{
    $date=input_string($input,'data');
    $selected=$input['pratos']??[];
    if (!valid_date($date) || $date<date('Y-m-d') || !is_array($selected) || count($selected)>60) throw new DomainException('Escolha hoje ou uma data futura e confira os pratos.');
    $ids=[];
    foreach ($selected as $id) {
        $id=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id) throw new DomainException('Selecione pratos válidos.');
        $ids[$id]=$id;
    }
    $db->beginTransaction();
    try {
        $db->prepare('INSERT IGNORE INTO cardapios_publicacoes (data) VALUES (?)')->execute([$date]);
        $query=$db->prepare('SELECT versao FROM cardapios_publicacoes WHERE data=? FOR UPDATE');
        $query->execute([$date]);
        if ((int)$query->fetchColumn()!==(int)($input['versao']??0)) throw new DomainException('O cardápio mudou. Atualize antes de publicar.');
        $query=$db->prepare('SELECT * FROM pratos WHERE id=? AND ativo=1 FOR UPDATE');
        $dishes=[];
        foreach ($ids as $id) {
            $query->execute([$id]);
            $dish=$query->fetch();
            if (!$dish) throw new DomainException('Um prato não está mais disponível. Atualize a seleção.');
            $dishes[]=$dish;
        }
        $db->prepare('UPDATE cardapios_dia SET ativo=0 WHERE data=? AND ativo=1')->execute([$date]);
        $query=$db->prepare('INSERT INTO cardapios_dia (data,prato_id,nome,composicao) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nome=VALUES(nome),composicao=VALUES(composicao),ativo=1,versao=versao+1');
        foreach ($dishes as $dish) $query->execute([$date,$dish['id'],$dish['nome'],$dish['composicao']]);
        $db->prepare('UPDATE cardapios_publicacoes SET versao=versao+1 WHERE data=?')->execute([$date]);
        $db->commit();
    } catch(Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function menu_snapshot(PDO $db, array $product, ?string $date=null, bool $lock=false): ?array
{
    if (empty($product['prato_id'])) return null;
    $query=$db->prepare('SELECT * FROM cardapios_dia WHERE prato_id=? AND data=? AND ativo=1'.($lock?' FOR UPDATE':''));
    $query->execute([$product['prato_id'],$date??date('Y-m-d')]);
    return $query->fetch() ?: null;
}

function sale_catalog(PDO $db, bool $onlyAvailable=false, array $includeIds=[]): array
{
    $query=$db->prepare('SELECT p.*,d.nome AS prato_nome,d.composicao,d.id AS cardapio_id,d.versao AS cardapio_versao
      FROM produtos p LEFT JOIN cardapios_dia d ON d.prato_id=p.prato_id AND d.data=? AND d.ativo=1
      WHERE p.ativo=1 ORDER BY p.categoria,p.prato_id,FIELD(p.tamanho,"P","M","G"),p.id');
    $query->execute([date('Y-m-d')]);
    $hasDishes=(int)$db->query('SELECT COUNT(*) FROM pratos WHERE ativo=1')->fetchColumn()>0;
    return array_values(array_filter($query->fetchAll(),static function(array $p) use($onlyAvailable,$includeIds,$hasDishes): bool {
        if (in_array((int)$p['id'],$includeIds,true)) return true;
        if ($p['categoria']==='marmita' && $hasDishes && (empty($p['prato_id']) || empty($p['cardapio_id']))) return false;
        return !$onlyAvailable || (bool)$p['disponivel_hoje'];
    }));
}

function item_customization(array $notes, int $id): string
{
    if (isset($notes[$id]) && !is_string($notes[$id])) throw new DomainException('Informe a alteração do item em texto.');
    $note=trim($notes[$id]??'');
    if (strlen($note)>500) throw new DomainException('Descreva a alteração de cada item em até 500 caracteres.');
    return $note;
}
