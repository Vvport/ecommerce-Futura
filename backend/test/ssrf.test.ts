import assert from "node:assert/strict";
import { test } from "node:test";

delete process.env.ALLOW_PRIVATE_TARGETS; // comportamento de produção
const { validateTargetUrl, resolvePublic } = await import("../src/monitor/ssrf.js");
const { httpCheck } = await import("../src/monitor/httpCheck.js");

test("bloqueia endereços internos e portas estranhas", () => {
  for (const u of ["http://127.0.0.1/", "http://localhost/", "http://169.254.169.254/latest/meta-data", "http://10.0.0.1/", "http://[::1]/", "http://servidor.local/", "ftp://x.com/", "http://user:pass@loja.com.br/", "http://loja.com.br:22/"]) {
    assert.throws(() => validateTargetUrl(u), u);
  }
});

test("aceita URLs normais", () => {
  for (const u of ["https://loja.com.br/", "http://www.loja.com.br:8080/x"]) assert.doesNotThrow(() => validateTargetUrl(u));
});

test("bloqueia domínio que resolve para IP interno", async () => {
  await assert.rejects(() => resolvePublic("localhost"), /interno/);
});

test("httpCheck não acessa serviço interno", async () => {
  const r = await httpCheck("http://127.0.0.1/", 1000);
  assert.equal(r.errorType, "blocked");
});
