# Guia do Mautic no Lab

O serviço `mautic` executa o Mautic com Apache. O MariaDB roda no
container `mautic-db`. A raiz da aplicação é `/var/www/html`, onde fica
`bin/console`. A interface fica em [mautic.lab.test/s/login](http://mautic.lab.test/s/login)
na configuração padrão do Lab.

## Qual usuário usar

| Usuário | Quando usar |
| --- | --- |
| `www-data` | Para rodar a CLI do Mautic, reconstruir o cache, consultar migrações e processar segmentos, campanhas ou filas. É o usuário da aplicação, então os arquivos gerados pela CLI ficam acessíveis ao Apache. |
| `root` | Para administração do container, como investigar arquivos com acesso restrito ou corrigir a propriedade de um arquivo específico após confirmar o problema. Mudanças permanentes de pacotes e arquivos da imagem pertencem ao Dockerfile. |

### Entrar como `www-data`

No terminal do host:

```bash
docker exec -it -u www-data -w /var/www/html mautic bash
```

Dentro do container:

```bash
whoami
php bin/console --version
php bin/console list mautic
php bin/console help mautic:campaigns:trigger
```

Use `exit` para voltar ao host. Para executar um comando direto do host:

```bash
docker exec -u www-data -w /var/www/html mautic php bin/console about
```

### Entrar como `root`

No terminal do host:

```bash
docker exec -it -u root -w /var/www/html mautic bash
```

Exemplos de diagnóstico dentro do container:

```bash
id
ls -ld config var/cache var/logs
ls -lt var/logs | head
df -h /var/www/html
```

Se abriu a sessão como `root` e precisa da CLI do Mautic, use
`su -s /bin/bash www-data` e execute o comando a partir de
`/var/www/html`. Rodar o console como `root` pode deixar arquivos de
cache e log com proprietário incorreto.

## Principais comandos da CLI

Rode os exemplos desta seção dentro do container como `www-data`.
Use `php bin/console help <comando>` para consultar as opções da versão
instalada.

| Comando após `php bin/console` | Uso |
| --- | --- |
| `about` | Mostra informações da aplicação, do PHP e do ambiente. |
| `list mautic` | Lista os comandos do Mautic disponíveis na instalação. |
| `cache:clear --env=prod` | Reconstrói o cache de produção do Symfony, como no diagnóstico do erro de login do Lab. |
| `mautic:cache:clear` | Limpa o cache de dados do Mautic, que inclui contagens de segmentos e dados de widgets. |
| `mautic:segments:stat` | Mostra os segmentos e onde são utilizados. |
| `mautic:segments:update` | Recalcula a participação dos contatos nos segmentos dinâmicos. |
| `mautic:campaigns:rebuild` | Atualiza a participação dos contatos nas campanhas. Também aceita o alias `mautic:campaigns:update`. |
| `mautic:campaigns:trigger` | Processa eventos de campanhas publicadas, que podem disparar ações como envios. |
| `mautic:broadcasts:send` | Processa contatos pendentes de receber um disparo programado. |
| `mautic:messages:send` | Processa a fila de mensagens do Mautic. |
| `messenger:consume email --time-limit=60` | Consome a fila de e-mail quando o transporte assíncrono está configurado. O limite permite rodar o worker por um período curto. |
| `mautic:webhooks:process` | Processa os webhooks enfileirados. |
| `doctrine:migrations:status` | Consulta o estado das migrações do banco. |
| `mautic:update:find` | Consulta se há uma versão nova do Mautic. |

[Referência da CLI do Mautic 7.1](https://docs.mautic.org/en/7.1/configuration/command_line_interface.html)

Para processar uma alteração em segmentos e campanhas manualmente, siga
esta ordem:

```bash
php bin/console mautic:segments:update &&
php bin/console mautic:campaigns:rebuild &&
php bin/console mautic:campaigns:trigger
```

Se quiser limitar a reconstrução a uma campanha, consulte
`php bin/console help mautic:campaigns:rebuild` e use
`--campaign-id=<id>`. Filas e campanhas usam a configuração da
instância e podem enviar mensagens ou chamar integrações.

## Diagnosticar falhas

No host, consulte os logs de inicialização e do Apache e teste o login:

```bash
docker logs --tail 100 mautic
curl -sS -L -o /dev/null -w 'HTTP %{http_code}\n' http://mautic.lab.test/s/login
```

Os logs da aplicação ficam em `/var/www/html/var/logs`. Dentro do
container, use `ls -lt var/logs` para identificar o arquivo mais recente
e leia suas últimas linhas com `tail`.

Se o console estiver funcionando, use `doctrine:migrations:status`
para investigar migrações pendentes. O comando `doctrine:migrations:migrate`
altera o esquema. Se os logs indicarem uma migração interrompida,
inspecione o estado do banco e faça backup antes de tentar reaplicá-la.

## Atualizar a versão no Docker

O código vem da imagem base fixada no [create-lab.sh](../create-lab.sh).
O comando `mautic:update:find` serve como consulta. Neste Lab, a
atualização é feita pelo Dockerfile. O `mautic:update:apply` tenta
sobrescrever arquivos do container em execução. Na tentativa de
atualizar de 7.1.2 para 7.2.3, o ZIP passou no teste de integridade.
A extração encontrou quatro arquivos da imagem que pertenciam a
`root` e eram somente leitura para `www-data`: `app.css`,
`libraries.css`, `app.js` e `libraries.js`, em `docroot/media/css`
e `docroot/media/js`. O Dockerfile gerado agora atribui esses
arquivos a `www-data` durante o build. A extração parcial deixou o
código incompatível com as dependências instaladas. Para recuperar a
aplicação, recrie o container com a imagem anterior e preserve os
volumes.

Faça backup do banco, da configuração e das mídias. Valide a nova
versão e suas migrações com uma cópia do banco. Altere a tag oficial no
script de criação e atualize o Dockerfile gerado em
`~/docker-shared/mautic`. A partir desse diretório no host:

```bash
docker compose build --pull mautic &&
docker compose up -d --force-recreate mautic
```

Confira a versão com `php bin/console --version`, os logs de
inicialização, o estado das migrações e a página de login. Veja os
volumes persistentes e os exemplos de backup no
[guia de administração do Docker](GUIA-DOCKER.md#mautic).
