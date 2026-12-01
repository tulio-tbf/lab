# Guia do n8n no Lab

A interface do n8n fica em [n8n.lab.test](http://n8n.lab.test) na configuração
padrão do Lab. O Traefik encaminha as requisições para o container `n8n`.
A instância usa SQLite e guarda os dados em `~/lab-data/n8n/data/.n8n`
no host.

## Qual usuário usar

| Usuário | Quando usar |
| --- | --- |
| `node` | Para rodar a CLI, executar workflows, exportar dados e conferir o acesso aos arquivos. É o usuário da aplicação e usa sua configuração persistente. |
| `root` | Para diagnóstico de permissões e administração do container. Use `node` para os comandos do n8n. |

No terminal do host, entre como `node`:

```bash
docker exec -it -u node n8n sh
```

Dentro do container, confira a versão e a ajuda:

```bash
id
n8n --version
n8n --help
n8n export:workflow --help
```

Use `exit` para voltar ao host. Para rodar um comando direto do host:

```bash
docker exec -u node n8n n8n --version
```

Para investigar algo que exija acesso de `root`, abra outra sessão:

```bash
docker exec -it -u root n8n sh
ls -ld /home/node/.n8n /data/arquivos
```

Repita a checagem como `node` quando precisar confirmar se o processo
da aplicação consegue ler ou gravar em determinado caminho.

## Principais comandos da CLI

Execute estes comandos dentro do container como `node`. Substitua
`ID_DO_WORKFLOW` pelo ID da automação. Use `--help` após o comando
para conferir as opções na versão instalada.

| Comando | Uso |
| --- | --- |
| `n8n list:workflow` | Lista os workflows e seus IDs. |
| `n8n execute --id=ID_DO_WORKFLOW` | Executa um workflow salvo. As ações do fluxo podem enviar mensagens, gravar dados ou chamar serviços externos. |
| `n8n publish:workflow --id=ID_DO_WORKFLOW` | Publica um workflow no n8n 2.x, habilitando seus gatilhos conforme a configuração do fluxo. |
| `n8n unpublish:workflow --id=ID_DO_WORKFLOW` | Despublica um workflow no n8n 2.x. |
| `n8n export:workflow --all --pretty --output=/data/arquivos/workflows.json` | Exporta os workflows em JSON para o diretório compartilhado. |
| `n8n import:workflow --input=/data/arquivos/workflows.json` | Importa workflows do arquivo. IDs já existentes podem ser sobrescritos. |
| `n8n export:credentials --all --output=/data/arquivos/credenciais.json` | Exporta as credenciais criptografadas. Para recuperá-las, preserve a chave da instância. Trate o arquivo e a chave como dados sensíveis. |

[Referência oficial da CLI do servidor n8n](https://docs.n8n.io/deploy/host-n8n/configure-n8n/use-the-command-line/)

## Arquivos e backup

O diretório `~/lab-data/n8n/arquivos` no host aparece como
`/data/arquivos` no container. Use o caminho interno nos nós de
leitura e gravação de arquivos. Esse é o diretório permitido pela
configuração `N8N_RESTRICT_FILE_ACCESS_TO` do Lab.

As exportações JSON servem para transferir workflows e credenciais.
Para recuperar a instância, preserve o banco SQLite e a configuração
que contém a chave de criptografia. Consulte o procedimento de
[backup do SQLite ativo](GUIA-DOCKER.md#backup-do-banco-sqlite-ativo)
no guia do Docker.

## Diagnosticar e atualizar

No host, confira o estado do container, os logs e a rota pelo Traefik:

```bash
docker ps -a --filter name='^/n8n$'
docker logs --tail 100 n8n
curl -sS -L -o /dev/null -w 'HTTP %{http_code}\n' http://n8n.lab.test/
```

Depois de fazer o backup, rode o script gerado pelo Lab:

```bash
cd ~/docker-shared/n8n
./update.sh
docker logs --tail 100 n8n
```

O script baixa a imagem definida no Compose, recria o container após
um download bem-sucedido e mostra a versão instalada. O Compose
gerado usa a tag `latest`. Confira também a interface e uma execução
de teste após a atualização.
