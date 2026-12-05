# Chef Gestor

Pedidos, cardápio, estoque, entregas, indicadores e financeiro de marmitaria.

## Como executar

Requer PHP 8.2+, PDO MySQL e MariaDB ou MySQL. Crie um banco vazio e um usuário dedicado. Copie [config/example.php](config/example.php) para config/local.php e configure a conexão. Use public/ como raiz pública.

    php database/migrate.php

Para testar com dados fictícios, exporte **HLD_DEMO=1** e **HLD_DEMO_PASSWORD** com uma senha escolhida para essa instalação, de 12 caracteres ou mais. Em seguida:

    php database/seed.php
    php -S 127.0.0.1:8080 -t public

O acesso inicial usa o usuário **admin** com a senha escolhida. Para carregar a demonstração ampliada, execute os scripts da pasta database na sequência indicada: seed-pratos.php, demo-realista.php, demo-custos.php e demo-vendas-diarias.php, nessa ordem. Use um banco separado para demonstrações.

## Licença

O código próprio está sob a [licença MIT](LICENSE). Marcas e imagens têm condições separadas e ficam fora dessa licença.
