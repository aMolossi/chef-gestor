<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
function api_response(array $body,int $status=200): never
{
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}
$path=trim(input_string($_GET,'r'),'/');
$method=$_SERVER['REQUEST_METHOD'];
$token=getenv('HLD_INTEGRATION_TOKEN') ?: (config()['integration_token']??'');
$header=$_SERVER['HTTP_AUTHORIZATION']??'';
if (strlen($token)<32) api_response(['erro'=>'Conector ainda não configurado.'],503);
if (!preg_match('/^Bearer (.+)$/',$header,$match) || !hash_equals($token,$match[1])) api_response(['erro'=>'Credencial inválida.'],401);
try {
    if ($path==='api/v1/cardapio' && $method==='GET') {
        $keys=array_flip(['sku','nome','categoria','tamanho','preco_centavos','disponivel_hoje','controla_estoque','saldo','prato_id','prato_nome','composicao']);
        $rows=array_map(static function($row) use($keys) { if($row['prato_nome'])$row['nome']=$row['prato_nome'].' · '.$row['tamanho'];return array_intersect_key($row,$keys); },sale_catalog(db()));
        api_response(['data'=>date('Y-m-d'),'produtos'=>$rows,'observacao'=>'Disponibilidade sujeita à conferência no aceite. Envie personalizacao por item quando necessário.']);
    }
    if ($path==='api/v1/pedidos' && $method==='POST') {
        if (!str_contains($_SERVER['CONTENT_TYPE']??'','application/json')) api_response(['erro'=>'Envie application/json.'],415);
        $body=file_get_contents('php://input',false,null,0,65537);
        if (strlen($body)>65536) api_response(['erro'=>'Corpo acima de 64 KB.'],413);
        try { $payload=json_decode($body,true,32,JSON_THROW_ON_ERROR); }
        catch(JsonException $error) { api_response(['erro'=>'JSON inválido.'],422); }
        if (!is_array($payload) || array_is_list($payload)) api_response(['erro'=>'Envie um objeto de pedido.'],422);
        $result=receive_external_order(db(),$payload,'automacao');
        api_response($result,$result['repetido']?200:201);
    }
    api_response(['erro'=>'Rota ou método inválido.'],405);
} catch(DomainException $error) {
    api_response(['erro'=>$error->getMessage()],$error->getCode()===409?409:422);
} catch(Throwable $error) {
    error_log((string)$error);
    api_response(['erro'=>'Falha temporária ao registrar. Reenvie com o mesmo identificador.'],503);
}
