<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/bootstrap.php';
if (!config()['demo']) throw new RuntimeException('Carga restrita à demonstração.');
$db=db();
$marker='seed_pratos_v1';
$query=$db->prepare('SELECT version FROM schema_migrations WHERE version=?');$query->execute([$marker]);
if ($query->fetch()) { echo "Pratos da demonstração já cadastrados.\n";exit; }
$ids=[];
foreach(json_decode(file_get_contents(__DIR__.'/pratos.json'),true,512,JSON_THROW_ON_ERROR) as $dish) {
    $query=$db->prepare('SELECT id FROM pratos WHERE nome=?');$query->execute([$dish['nome']]);
    $ids[]=(int)($query->fetchColumn()?:save_dish($db,$dish));
}
$query=$db->prepare('SELECT versao FROM cardapios_publicacoes WHERE data=?');$query->execute([date('Y-m-d')]);
$version=$query->fetchColumn();
if ($version===false) publish_menu($db,['data'=>date('Y-m-d'),'versao'=>0,'pratos'=>array_slice($ids,0,3)]);
$db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,?)')->execute([$marker,date('Y-m-d H:i:s')]);
echo count($ids)." pratos frequentes com P/M/G cadastrados. Cardápio de demonstração disponível hoje.\n";
