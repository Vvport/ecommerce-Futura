# Painel do cliente no admin do e-commerce

O cliente **não** recebe link do Monitorly. O painel aparece **dentro do admin da loja dele**, no e-commerce.
O Monitorly só entrega os dados; quem mostra é o e-commerce.

```
navegador (admin da loja)  ->  backend do e-commerce  ->  Monitorly
                               (guarda a chave)          GET /api/integration/client-panel
```

O que aparece para o cliente: **domínio** (em dia / vence em breve / expirado e a data), **certificado SSL**
e **replicação** com o ERP (**Envio** e **Recebimento**). Nada de IP, incidentes, logs ou dados internos.

## 1. No Monitorly

Gere uma chave e coloque no `.env` do Monitorly:

```bash
openssl rand -hex 32
```

```
ECOMMERCE_API_TOKEN=a-chave-gerada
```

Depois `docker compose up -d`. Sem essa chave a integração fica desligada.

## 2. No backend do e-commerce

Uma rota do admin que chama o Monitorly com a chave e devolve o JSON. Exemplo pronto em
[`painel-cliente.php`](painel-cliente.php).

- **Nunca** chame o Monitorly direto do navegador: a chave vazaria.
- O backend do e-commerce precisa conseguir acessar o endereço do Monitorly (`PUBLIC_URL`).

**Chamada:**

```
GET {PUBLIC_URL}/api/integration/client-panel?client=ID-DO-CLIENTE
GET {PUBLIC_URL}/api/integration/client-panel?store=ID-DA-LOJA
Authorization: Bearer {ECOMMERCE_API_TOKEN}
```

`ID-DO-CLIENTE` e `ID-DA-LOJA` são os mesmos IDs que o sistema interno manda para o Monitorly (`externalId`).

| Resposta | Quando |
| --- | --- |
| 200 | ok, JSON abaixo |
| 401 | chave errada |
| 404 | cliente/loja não existe no Monitorly |
| 503 | `ECOMMERCE_API_TOKEN` vazio no Monitorly |

**JSON:**

```json
{
  "client": "Moda Bella Boutique",
  "generatedAt": "2026-12-10T12:00:00-03:00",
  "stores": [
    {
      "externalId": "LOJ-1",
      "name": "Moda Bella - Loja principal",
      "site": "www.modabella.com.br",
      "domain": { "name": "modabella.com.br", "state": "ok", "expiresAt": "2027-07-08T00:00:00+00:00", "daysLeft": 209, "checkedAt": "..." },
      "ssl": { "state": "expiring", "expiresAt": "2026-12-22T00:00:00+00:00", "daysLeft": 11, "checkedAt": "..." },
      "replication": {
        "send":    { "status": "ok", "lastAt": "2026-12-10T11:58:00-03:00", "pending": 1 },
        "receive": { "status": "parado", "lastAt": "2026-12-10T06:00:00-03:00", "pending": 159 }
      }
    }
  ]
}
```

- `domain.state`: `ok`, `expiring` (30 dias ou menos), `expired`, `unknown`
- `ssl.state`: `ok`, `expiring`, `expired`, `invalid` (navegador não aceita), `none` (loja sem HTTPS), `unknown`
- `replication.*.status`: `ok`, `atrasado`, `parado`, `desconhecido`

## 3. Na tela do admin (Vue)

Copie [`frontend/src/components/ClientPanel.vue`](../frontend/src/components/ClientPanel.vue) para o e-commerce.
Ele não depende de nada do Monitorly (sem Tailwind, sem bibliotecas) e funciona em **Vue 2.7 e Vue 3**.

```vue
<template>
  <ClientPanel v-if="painel && !painel.erro" :data="painel" />
  <p v-else-if="painel">Painel indisponível no momento.</p>
</template>

<script>
import ClientPanel from './ClientPanel.vue'

export default {
  components: { ClientPanel },
  data: () => ({ painel: null }),
  async mounted() {
    this.painel = await fetch('/admin/painel-status').then((r) => r.json()) // a rota do passo 2
  },
}
</script>
```

O visual é escuro com azul, igual ao Monitorly. As cores ficam no começo do `<style>` (variáveis `--mcp-...`),
se quiserem deixar com a cara do admin do e-commerce. A mesma tela aparece no Monitorly, na página do cliente,
para a equipe ver o que o cliente está vendo.

**Usando Twig em vez de Vue:** passe o JSON para o template e monte a tela com os campos acima.
