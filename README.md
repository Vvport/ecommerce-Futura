# Monitorly

Painel interno da **Futura Sistemas** para monitorar as lojas virtuais e os servidores dos clientes.
Verifica cada loja de tempos em tempos, abre incidentes sozinho quando algo cai e avisa a equipe por e-mail e Discord.

> **Status:** primeira versão (MVP). Os clientes ainda são **fictícios** (arquivo `backend/seed/clients.json`)
> até a integração com o sistema interno ser definida. Veja [Ligar no sistema interno](#ligar-no-sistema-interno).

## O que já faz

- **Dashboard**: clientes, lojas, online / instável / offline, incidentes ativos, disponibilidade e tempo médio, atividades recentes, gráficos de 24h, 7 dias e 30 dias.
- **Monitoramento automático** (roda no servidor, com o painel aberto ou não):
  HTTP/HTTPS, código de resposta, erros 4xx e 5xx, timeout, tempo de resposta, falha de conexão, DNS, certificado SSL, vencimento do domínio e redirecionamento para outro domínio.
  Intervalo de 1, 3, 5 ou 10 minutos por loja. Antes de marcar offline ele **tenta de novo** (padrão: mais 2 vezes) para evitar alarme falso.
- **Incidentes**: abertos e fechados automaticamente, com tipo de falha, código HTTP, tempo de resposta, duração, histórico, comentários internos, responsável e status (Aberto, Em atendimento, Aguardando terceiros, Resolvido).
- **Alertas** por e-mail e Discord: site offline, voltou, lentidão, SSL perto de vencer, falhas recorrentes e incidente crítico. Dá para escolher quem recebe cada tipo. Alertas repetidos são agrupados.
- **Histórico e relatórios** com filtros por cliente, loja, período e tipo de ocorrência, e **relatório em PDF** por cliente.
- **Página da loja** com status em tempo real, verificação do domínio na hora, linha do tempo (online / instável / offline), gráfico, SSL, logs de cada verificação e incidentes.
- **Perfis** Administrador e Suporte técnico, com registro de ações (auditoria).

### Como ele decide o status

| Status | Quando |
| --- | --- |
| 🟢 **Online** | Respondeu normal, dentro do limite de tempo |
| 🟡 **Instável** | Respondeu, mas: lento, erro 4xx, redirecionou para outro domínio ou só respondeu depois de nova tentativa |
| 🔴 **Offline** | Falhou em todas as tentativas: timeout, DNS, conexão recusada, certificado SSL inválido ou erro 5xx |

Cada verificação fica salva (logs) e aparece na página da loja.

## Colocar no servidor da empresa

Precisa só de **Docker** com **Docker Compose** no servidor.

```bash
git clone https://github.com/Vvport/ecommerce-Futura.git monitorly
cd monitorly
cp .env.example .env
nano .env          # preencha DB_PASSWORD, JWT_SECRET, ADMIN_EMAIL, ADMIN_PASSWORD e PUBLIC_URL
docker compose up -d --build
```

Pronto. Abra `http://IP-DO-SERVIDOR:8080` e entre com o `ADMIN_EMAIL` e `ADMIN_PASSWORD` do `.env`.
No primeiro acesso o sistema pede para trocar a senha.

Para gerar o `JWT_SECRET`: `openssl rand -hex 32`

### Comandos úteis

```bash
docker compose ps                 # ver se está tudo rodando
docker compose logs -f worker     # ver as verificações acontecendo
docker compose logs -f api        # ver erros da API
git pull && docker compose up -d --build   # atualizar para uma versão nova
docker compose exec db pg_dump -U monitorly monitorly > backup.sql   # backup do banco
```

São 4 serviços: `db` (PostgreSQL), `api` (painel), `worker` (verificações e alertas) e `web` (site + proxy).

### HTTPS

O painel sobe em HTTP na porta 8080. Para usar com domínio e HTTPS, coloque na frente o proxy que a empresa já usa (Nginx, Caddy, Traefik, Cloudflare) apontando para essa porta, e mude `COOKIE_SECURE=true` e `PUBLIC_URL=https://...` no `.env`.

### Alertas

- **Discord**: no canal do suporte, *Configurações do canal → Integrações → Webhooks → Novo webhook → Copiar URL*. Cole em `DISCORD_WEBHOOK_URL`.
- **E-mail**: preencha `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS` e `SMTP_FROM`.

Depois de mudar o `.env`, rode `docker compose up -d`. Em **Configurações** tem um botão para mandar mensagem de teste.
Quem recebe cada tipo de alerta por e-mail é escolhido em **Funcionários**.

## Ligar no sistema interno

Toda a parte de clientes passa por um único arquivo: `backend/src/clients/source.ts`.
O resto do sistema não precisa mudar. Duas opções:

**1. O sistema interno expõe uma URL (API) que devolve os clientes em JSON** (mais simples).
No `.env`:

```
CLIENT_SOURCE=http
CLIENT_SOURCE_URL=https://sistema-interno/api/clientes-monitorly
CLIENT_SOURCE_TOKEN=token-se-precisar
DEMO_HISTORY=false
```

O JSON esperado (mesmo formato do arquivo `backend/seed/clients.json`):

```json
[
  {
    "externalId": "ID do cadastro do cliente",
    "internalCode": "identificador interno",
    "name": "Nome da empresa",
    "email": "contato@cliente.com.br",
    "phone": "(11) 0000-0000",
    "status": "ativo",
    "notes": "observações",
    "stores": [
      { "externalId": "ID da loja", "name": "Loja principal", "url": "https://www.loja.com.br" }
    ]
  }
]
```

**2. Ler direto de outro banco ou outro formato**: criar uma classe nova em `source.ts` que implemente `ClientSource` (uma função `fetchClients()` que devolve a lista acima).

A sincronização roda sozinha a cada `CLIENT_SYNC_MINUTES` (padrão 30) e também pelo botão **Sincronizar agora** em Clientes.
Observações internas e configurações de monitoramento feitas no painel não são apagadas pela sincronização.

> Para apagar os dados fictícios antes de ligar no sistema real: `docker compose down -v` (apaga o banco) e suba de novo com `DEMO_HISTORY=false`.

## Segurança

- Senhas com bcrypt, sessão em cookie `httpOnly` + `SameSite=strict`, limite de tentativas de login.
- Permissões por perfil checadas na API (não só na tela).
- **Proteção contra SSRF**: o monitor só acessa endereços públicos. Bloqueia `localhost`, redes internas (10.x, 192.168.x, 172.16–31.x), 169.254.x e outros; só portas 80, 443, 8080 e 8443; cada redirecionamento é checado de novo e o IP validado é o mesmo usado na conexão (evita DNS rebinding).
- Limite de requisições na API, validação de todos os dados recebidos, cabeçalhos de segurança.
- Credenciais (banco, SMTP, Discord, sistema interno) ficam só no `.env`, que não vai para o Git.
- Auditoria de logins, tentativas falhas e ações administrativas.

> Se precisar monitorar **servidores da rede interna** (IP privado), existe a opção `ALLOW_PRIVATE_TARGETS=true`, mas ela desliga a proteção contra SSRF. Só use se entender o risco.

## Desenvolvimento

Precisa de Node 20+ e PostgreSQL.

```bash
# banco (exemplo com Docker)
docker run -d --name monitorly-db -e POSTGRES_USER=monitorly -e POSTGRES_PASSWORD=monitorly -e POSTGRES_DB=monitorly -p 5432:5432 postgres:16-alpine

cd backend && npm install
DEMO_HISTORY=true npm run dev        # API em http://localhost:4000
npm run dev:worker                   # em outro terminal: verificações
npm test                             # testes

cd ../frontend && npm install && npm run dev   # painel em http://localhost:5173
```

Login local padrão: `admin@futurasistemas.com.br` / `admin123` (troque no primeiro acesso).

### Estrutura

```
backend/
  src/server.ts          API (Express)
  src/worker.ts          worker: fila de verificações no PostgreSQL, alertas, sincronização
  src/monitor/           verificação HTTP, SSL, domínio, regras de status, proteção SSRF
  src/notify/            fila e envio de alertas (e-mail e Discord)
  src/clients/source.ts  PONTO DE INTEGRAÇÃO com o sistema interno
  src/reports/pdf.ts     relatório PDF
  src/db/migrations/     estrutura do banco
  seed/clients.json      clientes fictícios
frontend/                painel (React + TypeScript + Tailwind)
docker-compose.yml       sobe tudo no servidor
```

### Lojas de demonstração

Os clientes fictícios apontam para sites públicos que simulam cada situação:
`example.com` (online), `httpbin.org/delay/4` (lenta → instável), `httpbin.org/status/503` (offline),
`expired.badssl.com` (SSL vencido → offline), um domínio que não existe (DNS → offline) e um redirecionamento para outro domínio (instável).
