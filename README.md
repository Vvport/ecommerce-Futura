# Monitorly

Painel interno da **Futura Sistemas** para monitorar as lojas virtuais e os servidores dos clientes.
Verifica cada loja de tempos em tempos, abre incidentes sozinho quando algo cai e avisa a equipe por e-mail e Discord.

Feito na mesma linha do e-commerce da empresa: **PHP (Laravel)** no servidor e **Vue** no painel, com **PostgreSQL**.

> **Status:** primeira versão (MVP). Os clientes ainda são **fictícios** (arquivo `backend/database/seed/clients.json`)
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
- **Velocidade da loja (nota do Google)**: uma vez por dia o Monitorly pede ao Google PageSpeed Insights a nota de 0 a 100 de cada loja, no celular e no computador.
  Mostra na página da loja a nota, os tempos principais, o que melhorar (do mais importante para o menos, já em português) e o gráfico da nota nos últimos 90 dias.
  A nota do celular aparece na lista de lojas e o relatório PDF do cliente ganha a seção "Velocidade das lojas". Veja [Velocidade da loja](#velocidade-da-loja-google-pagespeed).
- **Alerta de mudança estranha**: avisa quando a página inicial da loja muda do nada, o que pode ser invasão ou erro de deploy.
  Avisa como **possível invasão** (vermelho) quando aparece código carregado de um domínio de fora que a loja não usava, e como **página mudou** (amarelo) quando o título muda, a página fica quase vazia ou boa parte do texto muda de uma vez.
  Aparece na página da loja, com o botão **Aceitar mudança como nova base**, e na lista de lojas. Veja [Mudança estranha na página](#mudança-estranha-na-página).
- **Servidor principal (ataques)**: um agente pequeno instalado no servidor do e-commerce lê os acessos do Nginx/Apache a cada minuto e avisa de **DDoS**, **IP acessando demais**, **força bruta no login**, **varredura procurando falhas** (.env, wp-login, SQL injection), **muitos erros 5xx**, **SYN flood**, **CPU/memória/disco no limite** e **servidor sem sinal**.
  Tela **Servidores** com gráfico de acessos, IPs que mais acessam e histórico. Veja [Servidor principal](#servidor-principal-ataques).

- **Teste de outros lugares**: sondas pequenas instaladas em outras cidades (um VPS barato serve) também testam as lojas.
  Quando o servidor principal não consegue acessar uma loja, as sondas testam na hora e a loja **só fica Offline se mais da metade dos locais concordar**.
  Assim a internet do servidor não gera alarme falso. Tela **Locais de teste** e card na página da loja com o resultado de cada local. Veja [Teste de outros lugares](#teste-de-outros-lugares).

- **Painel do cliente**: tela simples que aparece **dentro do admin do e-commerce** do cliente, com o vencimento do **domínio**, a validade do **certificado SSL** e o status da **replicação** com o ERP (**Envio** e **Recebimento** separados).
  O cliente não recebe link do Monitorly. Sem dados internos (IPs, incidentes, logs). A equipe vê a mesma tela na página do cliente. Veja [Painel do cliente](#painel-do-cliente).

### Como ele decide o status

| Status | Quando |
| --- | --- |
| 🟢 **Online** | Respondeu normal, dentro do limite de tempo |
| 🟡 **Instável** | Respondeu, mas: lento, erro 4xx, redirecionou para outro domínio ou só respondeu depois de nova tentativa |
| 🔴 **Offline** | Falhou em todas as tentativas: timeout, DNS, conexão recusada, certificado SSL inválido ou erro 5xx |

Cada verificação fica salva (logs) e aparece na página da loja.

## Por que Laravel e Vue

- **Vue** é o mesmo que o e-commerce já usa no navegador, então quem mexe na loja já sabe mexer no painel.
- **Laravel** é o framework PHP mais usado. Ele já traz pronto o que o Monitorly precisa: login, permissões, fila de tarefas,
  agendador (rodar coisas a cada X minutos), envio de e-mail e migrações do banco. Assim tem menos código feito na mão
  e qualquer programador PHP entende a estrutura.
- O **Twig** do e-commerce não entra aqui porque o painel é todo em Vue (as telas são montadas no navegador).
  No servidor só existem dois modelos de texto (e-mail de alerta e PDF), feitos em Blade, o "Twig do Laravel".

## Colocar no servidor da empresa

Precisa só de **Docker** com **Docker Compose** no servidor.

```bash
git clone https://github.com/Vvport/ecommerce-Futura.git monitorly
cd monitorly
cp .env.example .env
nano .env          # preencha DB_PASSWORD, APP_KEY, ADMIN_EMAIL, ADMIN_PASSWORD e PUBLIC_URL
docker compose up -d --build
```

Pronto. Abra `http://IP-DO-SERVIDOR:8080` e entre com o `ADMIN_EMAIL` e `ADMIN_PASSWORD` do `.env`.
No primeiro acesso o sistema pede para trocar a senha.

Para gerar o `APP_KEY`: `echo "base64:$(openssl rand -base64 32)"` e cole o resultado no `.env`.

### Comandos úteis

```bash
docker compose ps                 # ver se está tudo rodando
docker compose logs -f worker     # ver as verificações acontecendo
docker compose logs -f scheduler  # ver o agendador (fila, alertas, sincronização)
docker compose logs -f api        # ver erros da API
git pull && docker compose up -d --build   # atualizar para uma versão nova
docker compose exec db pg_dump -U monitorly monitorly > backup.sql   # backup do banco
```

São 6 serviços:

| Serviço | O que faz |
| --- | --- |
| `db` | PostgreSQL (dados e também a fila de verificações) |
| `api` | Laravel com php-fpm (a API do painel) |
| `worker` | faz as verificações dos sites (2 por padrão, mude em `WORKER_REPLICAS`) |
| `pagespeed` | mede a velocidade das lojas no Google PageSpeed (uma vez por dia) |
| `scheduler` | a cada poucos segundos coloca na fila as lojas que precisam ser verificadas, decide a votação das sondas, envia os alertas, sincroniza os clientes e apaga dados antigos |
| `web` | nginx: mostra o painel (Vue) e encaminha `/api` para o Laravel |

Na primeira subida ele cria as tabelas, o primeiro administrador e carrega os clientes sozinho.

### HTTPS

O painel sobe em HTTP na porta 8080. Para usar com domínio e HTTPS, coloque na frente o proxy que a empresa já usa (Nginx, Caddy, Traefik, Cloudflare) apontando para essa porta, e mude `SESSION_SECURE_COOKIE=true` e `PUBLIC_URL=https://...` no `.env`.

### Alertas

- **Discord**: no canal do suporte, *Configurações do canal → Integrações → Webhooks → Novo webhook → Copiar URL*. Cole em `DISCORD_WEBHOOK_URL`.
- **E-mail**: preencha `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` e `MAIL_FROM_ADDRESS` (porta 465 usa `MAIL_SCHEME=smtps`).

Depois de mudar o `.env`, rode `docker compose up -d`. Em **Configurações** tem um botão para mandar mensagem de teste.
Quem recebe cada tipo de alerta por e-mail é escolhido em **Funcionários**.

### Aviso de SSL vencendo

Aviso **só para a equipe** (suporte e programadores). O cliente nunca recebe.

- Roda 1 vez por dia às `EXPIRY_REPORT_TIME` (padrão `08:00`, horário de Brasília).
- Avisa quando uma loja chega a **30, 15 e 7 dias** do vencimento (mude em `EXPIRY_MILESTONES`) e quando **vence**. Cada marco é avisado uma vez só. Se o certificado for renovado, começa do zero.
- Como os vencimentos costumam cair no mesmo dia, **não manda um alerta por loja**: manda **uma mensagem só** no Discord e **um e-mail só** (os funcionários vão em cópia oculta), com um **PDF anexo** listando o **ID de cada cliente**, a loja, o endereço, a data e quantos dias faltam. O PDF é só dos certificados SSL.
- Recebe o e-mail quem estiver marcado em *SSL próximo do vencimento* na tela **Funcionários**. No Discord, o tipo precisa estar ligado em **Configurações**.
- Se o Discord e o e-mail falharem, tenta de novo no dia seguinte.

```bash
docker compose exec api php artisan monitorly:expiry-report --dry-run        # só mostra quantos tem
docker compose exec api php artisan monitorly:expiry-report --pdf=/tmp/v.pdf # só gera o PDF
docker compose exec api php artisan monitorly:expiry-report --force          # manda agora, mesmo sem marco novo
```

### Velocidade da loja (Google PageSpeed)

Precisa de uma chave grátis do Google (sem ela o Google recusa quase todas as análises):

1. Entre em <https://developers.google.com/speed/docs/insights/v5/get-started> e clique em **Get a Key** (ou no Google Cloud: *APIs e serviços → Ativar "PageSpeed Insights API" → Credenciais → Criar chave de API*).
2. Cole a chave em `PAGESPEED_API_KEY` no `.env` e rode `docker compose up -d`.

A cota grátis é de 25.000 análises por dia. Cada loja usa 2 por dia (celular e computador), então dá para mais de 10.000 lojas.

- Roda todo dia no horário de `PAGESPEED_TIME` (padrão `04:00`). Também tem o botão **Analisar agora** na página da loja.
- Quem acessa a loja é o Google, não o servidor da empresa. Por isso a loja precisa estar aberta na internet.
- As análises rodam no serviço `pagespeed`, separado do `worker`, porque cada uma demora até 1 minuto e não pode atrasar as verificações de "está no ar".
- O histórico fica guardado por `PAGESPEED_RETENTION_DAYS` dias (padrão 365).

**Como ler a nota:** 90 a 100 é boa (verde), 50 a 89 precisa melhorar (amarelo), 0 a 49 é ruim (vermelho).
A nota do celular quase sempre é menor, porque o Google simula um celular comum com internet lenta. É a que mais importa para o Google.
A nota muda um pouco de uma análise para outra (5 pontos para cima ou para baixo é normal). Olhe a tendência no gráfico.

### Mudança estranha na página

Não precisa configurar nada. Funciona junto com a verificação normal, usando a mesma página que já é baixada.

- **Primeira verificação**: o Monitorly guarda um "retrato" da página inicial (título, texto e domínios de fora que ela carrega). Esse retrato é a **base**.
- **Nas próximas**: compara com a base. Preço, data, hora, estoque, contadores e códigos de segurança (tokens) são ignorados, para não dar alarme falso.
- **Mudanças pequenas** (produto novo, texto do dia a dia): a base acompanha sozinha, sem avisar.
- **Possível invasão** (crítico): apareceu script, iframe ou formulário de um domínio que a página não usava (ex.: um script que rouba cartão). Esse alerta **não fecha sozinho**: alguém precisa conferir e aceitar.
- **Página mudou** (atenção): o título mudou, a página ficou quase vazia, ou `contentChangePercent`% do texto mudou de uma vez (padrão 50%, muda em **Configurações**). Se a página voltar ao normal, o alerta fecha sozinho.
- O aviso vai por e-mail e Discord **uma vez** por alerta. Só avisa de novo se aparecer mais um domínio de fora.
- Quando a mudança for legítima (site novo, troca de plataforma), clique em **Aceitar mudança como nova base** na página da loja. Fica registrado na auditoria quem aceitou.
- Lojas cuja página inicial muda demais sozinha podem ter o alerta desligado em **Configurar** na página da loja.
- Lojas feitas só em JavaScript (a página chega quase sem texto) só recebem o alerta de domínio novo e de título.

### Servidor principal (ataques)

De fora não dá para saber se é ataque, só que o site ficou lento. Por isso existe um **agente**: um arquivo PHP que roda no servidor do e-commerce pelo cron, a cada minuto.

**Instalar:**

1. No Monitorly, entre em **Servidores → Adicionar servidor** (precisa ser administrador).
2. Aparecem o token e os comandos prontos (escolha Nginx ou Apache). Copie e rode no servidor do e-commerce como root.
3. Em até 2 minutos o servidor aparece com os números.

Precisa de PHP 7.4 ou mais novo no servidor (o e-commerce já usa) e que o servidor consiga acessar o endereço do Monitorly (`PUBLIC_URL`).
O log precisa estar no formato padrão (`combined`), que é o padrão do Nginx e do Apache. Se o log estiver em outro lugar, mude `access_logs` no `/opt/monitorly-agent/agent.ini` (pode ter vários, separados por vírgula).

**O que o agente manda:** só contagens (acessos, IPs diferentes, erros, tentativas de login, pedidos suspeitos), os 10 IPs que mais acessaram e uso de CPU, memória, disco e conexões. **Não** manda o log inteiro nem dados de clientes. Teste com `php monitorly-agent.php --dry-run`, que mostra o que seria enviado.

**O que dispara alerta** (limites mudam em **Configurações → Servidor principal**):

| Alerta | Quando |
|---|---|
| Possível ataque DDoS | acessos/min acima de 600 **e** 5 vezes acima da média das últimas 24h |
| IP acessando demais | um IP com mais de 120 acessos/min |
| Força bruta no login | um IP com 10+ tentativas de login (POST em /login, /admin, /minha-conta...) por minuto |
| Varredura procurando falhas | um IP com 15+ pedidos tipo `.env`, `.git`, `wp-login`, `phpmyadmin`, `union select`, `../` |
| Muitos erros 5xx | 20% ou mais dos acessos com erro do servidor |
| SYN flood | 100+ conexões presas em SYN_RECV |
| Sobrecarregado / disco | carga 2x o número de CPUs, memória 95%+, disco 90%+ |
| Sem sinal | agente sem mandar dados por 5 minutos (servidor caiu, travou ou o cron parou) |

Cada alerta vai por e-mail e Discord **uma vez** quando começa, e fecha sozinho 5 minutos depois que para. O Monitorly **avisa**, não bloqueia: para bloquear um IP use o firewall do servidor (ex.: `ufw deny from IP`) ou o Cloudflare.

## Teste de outros lugares

Evita alarme falso quando o problema é a internet do **servidor do Monitorly**, e não a loja.

**Como funciona**

1. O servidor principal testa as lojas como sempre.
2. Se ele **não consegue acessar** uma loja, não marca Offline na hora: pede para as **sondas** testarem a mesma loja.
3. A loja só fica **Offline** (com incidente e alerta) se **mais da metade** dos locais (servidor principal + sondas) também não acessar.
   Empate não derruba. Ex.: com 2 sondas, precisa de 2 dos 3 locais falhando.
4. Se a maioria acessou, a loja fica Online e o log mostra de onde falhou. Se isso acontecer com 3 ou mais lojas em 10 minutos, chega o alerta **"Servidor principal com problema para acessar a internet"**.
5. Sonda sem dar sinal por 3 minutos sai da votação e a equipe recebe o alerta **"Sonda sem sinal"**.
6. Sem nenhuma sonda (ou todas sem sinal), funciona só com o servidor principal, igual antes.
7. As sondas que não responderem em 60 segundos ficam de fora daquela votação.

Fora as confirmações, cada sonda testa cada loja a cada 5 minutos, só para mostrar na página da loja.
Os tempos mudam em **Configurações → Teste de outros lugares**. O alerta é o tipo *Local de teste com problema*.

**Instalar uma sonda** (precisa ser administrador):

1. Arrume uma máquina Linux em **outra cidade ou outra internet** (um VPS barato serve). Ela precisa abrir o endereço do Monitorly (`PUBLIC_URL`).
2. No Monitorly: **Locais de teste → Adicionar sonda**, dê nome e cidade.
3. Copie os comandos que aparecem e rode na máquina. O `--test` confere a ligação sem mandar nada. A última linha coloca a sonda no cron.
4. Em até 1 minuto ela aparece como **Funcionando**.

A sonda é um arquivo PHP só (`backend/resources/probe/monitorly-probe.php`, PHP 7.4+ com `php-curl`). Ela só testa os endereços que o Monitorly manda,
não acessa endereços internos (10.x, 192.168.x...) e não segue redirecionamentos. Log em `/opt/monitorly-probe/probe.log`.

## Painel do cliente

Tela simples que o **cliente** vê **dentro do admin do e-commerce** (ele não recebe link do Monitorly).
O Monitorly entrega os dados por uma API com chave (`ECOMMERCE_API_TOKEN`) e o e-commerce mostra.
**Como ligar no e-commerce:** [integracao-ecommerce/README.md](integracao-ecommerce/README.md) (tem exemplo em PHP e o componente Vue pronto para copiar).

**O que o cliente vê**, para cada loja:

| Item | O que mostra |
| --- | --- |
| Domínio | Em dia / Vence em breve (30 dias ou menos) / Expirado, com a data e quantos dias faltam |
| Certificado SSL | Válido / Vence em breve / Vencido / Com problema / Sem HTTPS, com a data |
| Replicação · Envio | Da loja para o ERP (pedidos e cadastros): Funcionando / Atrasada / Parada, última sincronização e quantos itens na fila |
| Replicação · Recebimento | Do ERP para a loja: o mesmo |

Domínio e SSL vêm das verificações que o Monitorly já faz. **Não** mostra IPs, incidentes, logs, mensagens de erro, e-mail do cliente nem nada do painel interno.
No Monitorly, em **Clientes → (cliente)**, o card **Painel do cliente** mostra exatamente o que o cliente está vendo.

### Ligar a replicação de verdade

> **Hoje a replicação mostra dados fictícios.** Ainda falta combinar com os programadores de onde vem o status.

Tudo passa por um único ponto: `backend/app/Replication/ReplicationSource.php`. Duas opções:

**1. A replicação expõe uma URL que devolve o status em JSON** (mais simples). No `.env`:

```
REPLICATION_SOURCE=http
REPLICATION_SOURCE_URL=https://replicacao/api/status
REPLICATION_SOURCE_TOKEN=token-se-precisar
```

O Monitorly chama `GET REPLICATION_SOURCE_URL?client=ID-do-cliente&store=ID-da-loja` (os mesmos IDs que vêm do sistema interno, `externalId`),
com `Authorization: Bearer TOKEN` se tiver token, e espera:

```json
{
  "send":    { "status": "ok", "lastAt": "2026-12-10T10:00:00-03:00", "pending": 0 },
  "receive": { "status": "ok", "lastAt": "2026-12-10T09:58:00-03:00", "pending": 3 }
}
```

- `send` = envio (loja → ERP). `receive` = recebimento (ERP → loja).
- `status`: `ok`, `atrasado` ou `parado` (também aceita `running`, `delayed`, `stopped`, `error`).
- `status` é opcional. Sem ele, o Monitorly decide pelo `lastAt`: até `REPLICATION_LATE_MINUTES` (padrão 15) sem sincronizar = funcionando; até `REPLICATION_STOPPED_MINUTES` (padrão 60) = atrasada; mais que isso = parada.
- `pending` (itens esperando na fila) é opcional.
- Qualquer outro campo é ignorado e **não** vai para o cliente (pode mandar mensagem de erro técnica sem medo).
- Se a URL não responder, o painel mostra "Sem informação" (o erro fica só no log do Monitorly).
- A resposta fica guardada por 1 minuto, para não sobrecarregar a replicação.

**2. Ler de outro jeito** (direto do banco da replicação, por exemplo): criar uma classe em `backend/app/Replication/` que implemente `ReplicationSource` (função `fetch()` que devolve o formato acima) e escolher ela em `Replication::source()`.

## Ligar no sistema interno

Toda a parte de clientes passa por um único ponto: `backend/app/Clients/ClientSource.php`.
O resto do sistema não precisa mudar. Duas opções:

**1. O sistema interno expõe uma URL (API) que devolve os clientes em JSON** (mais simples).
No `.env`:

```
CLIENT_SOURCE=http
CLIENT_SOURCE_URL=https://sistema-interno/api/clientes-monitorly
CLIENT_SOURCE_TOKEN=token-se-precisar
DEMO_HISTORY=false
```

O JSON esperado (mesmo formato do arquivo `backend/database/seed/clients.json`):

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

**2. Ler direto de outro banco ou outro formato**: criar uma classe nova em `backend/app/Clients/` que implemente `ClientSource` (uma função `fetchClients()` que devolve a lista acima) e escolher ela em `ClientSync::source()`. Se for ler do banco do e-commerce, dá para usar uma segunda conexão do Laravel em `config/database.php`.

A sincronização roda sozinha a cada `CLIENT_SYNC_MINUTES` (padrão 30) e também pelo botão **Sincronizar agora** em Clientes.
Observações internas e configurações de monitoramento feitas no painel não são apagadas pela sincronização.

> Para apagar os dados fictícios antes de ligar no sistema real: `docker compose down -v` (apaga o banco) e suba de novo com `DEMO_HISTORY=false`.

## Segurança

- Senhas com bcrypt, sessão do Laravel em cookie `httpOnly` + `SameSite=strict` (criptografada), proteção CSRF, limite de tentativas de login.
- Permissões por perfil checadas na API (não só na tela).
- **Proteção contra SSRF**: o monitor só acessa endereços públicos. Bloqueia `localhost`, redes internas (10.x, 192.168.x, 172.16–31.x), 169.254.x e outros; só portas 80, 443, 8080 e 8443; cada redirecionamento é checado de novo e o IP validado é o mesmo usado na conexão (evita DNS rebinding).
- Limite de requisições na API, validação de todos os dados recebidos, cabeçalhos de segurança.
- Credenciais (banco, SMTP, Discord, sistema interno) ficam só no `.env`, que não vai para o Git.
- Auditoria de logins, tentativas falhas e ações administrativas.

> Se precisar monitorar **servidores da rede interna** (IP privado), existe a opção `ALLOW_PRIVATE_TARGETS=true`, mas ela desliga a proteção contra SSRF. Só use se entender o risco.

## Desenvolvimento

Precisa de PHP 8.3 (com `pdo_pgsql`), Composer, Node 20+ e PostgreSQL.

```bash
# banco (exemplo com Docker)
docker run -d --name monitorly-db -e POSTGRES_USER=monitorly -e POSTGRES_PASSWORD=monitorly -e POSTGRES_DB=monitorly -p 5432:5432 postgres:16-alpine

cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan monitorly:setup          # cria tabelas, admin, clientes fictícios e histórico de demonstração
php artisan serve --port=8000        # API em http://localhost:8000
php artisan queue:work               # em outro terminal: faz as verificações
php artisan queue:work --queue=pagespeed   # em outro terminal: nota de velocidade (precisa de PAGESPEED_API_KEY)
php artisan schedule:work            # em outro terminal: agendador
php artisan test                     # testes (usa o banco monitorly_test)

cd ../frontend && npm install && npm run dev   # painel em http://localhost:5173
```

Login local padrão: `admin@futurasistemas.com.br` / `admin123` (troque no primeiro acesso).

### Estrutura

```
backend/                       Laravel
  app/Monitor/                 verificação HTTP, SSL, domínio, regras de status, proteção SSRF
  app/Monitor/ContentWatch.php alerta de mudança estranha (PageFingerprint.php = "retrato" da página)
  app/Jobs/CheckStore.php      tarefa da fila: verifica uma loja
  app/Console/Commands/        agendador: enfileirar verificações, enviar alertas, sincronizar, limpar
  app/PageSpeed/               nota de velocidade (Google PageSpeed Insights)
  app/Alerts/                  fila e envio de alertas (e-mail e Discord)
  app/Servers/ServerWatch.php  regras de ataque do servidor principal (DDoS, força bruta, varredura...)
  resources/agent/             agente que roda no servidor do e-commerce
  app/Probes/Consensus.php     teste de outros lugares: votação entre servidor principal e sondas
  resources/probe/             sonda que roda em outra cidade
  app/Clients/ClientSource.php PONTO DE INTEGRAÇÃO com o sistema interno
  app/ClientPanel/             dados do painel do cliente (API para o e-commerce em Http/Controllers/IntegrationController.php)
  app/Replication/             status da replicação (e-commerce <-> ERP) para o painel do cliente; PONTO DE INTEGRAÇÃO em ReplicationSource.php
  app/Http/Controllers/        API do painel
  resources/views/             modelo do e-mail de alerta e do relatório PDF
  database/migrations/         estrutura do banco
  database/seed/clients.json   clientes fictícios
  routes/web.php               rotas da API (/api/...)
  routes/console.php           o que roda sozinho e de quanto em quanto tempo
frontend/                      painel (Vue 3 + TypeScript + Tailwind)
  src/pages/                   uma tela por arquivo
  src/components/              peças reaproveitadas (gráficos, selos de status...)
docker-compose.yml             sobe tudo no servidor
```

### Lojas de demonstração

Os clientes fictícios apontam para sites públicos que simulam cada situação:
`example.com` (online), `httpbin.org/delay/4` (lenta → instável), `httpbin.org/status/503` (offline),
`expired.badssl.com` (SSL vencido → offline), um domínio que não existe (DNS → offline) e um redirecionamento para outro domínio (instável).
