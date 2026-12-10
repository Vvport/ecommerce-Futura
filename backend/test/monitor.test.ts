import assert from "node:assert/strict";
import http from "node:http";
import { after, before, describe, test } from "node:test";

process.env.ALLOW_PRIVATE_TARGETS = "true"; // só para os testes conseguirem usar um servidor local

const { httpCheck } = await import("../src/monitor/httpCheck.js");
const { classify } = await import("../src/monitor/classify.js");
const { isPublicIp } = await import("../src/monitor/ssrf.js");

let server: http.Server;
let base = "";

before(async () => {
  server = http.createServer((req, res) => {
    if (req.url === "/ok") return res.end("ok");
    if (req.url === "/slow") return setTimeout(() => res.end("slow"), 400);
    if (req.url === "/hang") return; // nunca responde
    if (req.url === "/500") return (res.statusCode = 500), res.end();
    if (req.url === "/404") return (res.statusCode = 404), res.end();
    if (req.url === "/redir-same") return res.writeHead(301, { location: "/ok" }).end();
    if (req.url === "/redir-loop") return res.writeHead(302, { location: "/redir-loop" }).end();
    if (req.url === "/redir-other") return res.writeHead(302, { location: "http://127.0.0.2:1/x" }).end();
    res.statusCode = 200;
    res.end();
  });
  await new Promise<void>((r) => server.listen(0, "127.0.0.1", r));
  base = `http://127.0.0.1:${(server.address() as any).port}`;
});
after(() => server.close());

describe("verificação HTTP (servidor local, liberado só nos testes)", () => {
  test("resposta normal", async () => {
    const r = await httpCheck(`${base}/ok`, 2000);
    assert.equal(r.httpCode, 200);
    assert.equal(r.errorType, null);
    assert.ok(r.responseMs! >= 0);
  });
  test("erro 500", async () => assert.equal((await httpCheck(`${base}/500`, 2000)).errorType, "http_5xx"));
  test("erro 404", async () => assert.equal((await httpCheck(`${base}/404`, 2000)).errorType, "http_4xx"));
  test("timeout", async () => {
    const r = await httpCheck(`${base}/hang`, 500);
    assert.equal(r.ok, false);
    assert.equal(r.errorType, "timeout");
  });
  test("segue redirecionamento", async () => {
    const r = await httpCheck(`${base}/redir-same`, 2000);
    assert.equal(r.httpCode, 200);
    assert.equal(r.redirects.length, 1);
  });
  test("loop de redirecionamento", async () => assert.equal((await httpCheck(`${base}/redir-loop`, 2000)).errorType, "too_many_redirects"));
  test("conexão recusada", async () => assert.equal((await httpCheck("http://127.0.0.1:1/", 2000)).errorType, "connection"));
  test("protocolo inválido", async () => assert.equal((await httpCheck("file:///etc/passwd", 2000)).errorType, "blocked"));
});

describe("SSRF", () => {
  test("IPs internos não são públicos", () => {
    for (const ip of ["127.0.0.1", "10.0.0.5", "192.168.1.10", "172.16.3.4", "169.254.169.254", "0.0.0.0", "::1", "fc00::1", "::ffff:127.0.0.1", "100.64.0.1"]) {
      assert.equal(isPublicIp(ip), false, ip);
    }
  });
  test("IPs públicos são aceitos", () => {
    for (const ip of ["8.8.8.8", "200.160.2.3", "2606:4700:4700::1111"]) assert.equal(isPublicIp(ip), true, ip);
  });
});

describe("classificação", () => {
  const ok = (ms: number, extra: any = {}) => ({ ok: true, httpCode: 200, responseMs: ms, finalUrl: "https://loja.com.br/", redirects: [], errorType: null, errorMessage: null, ...extra });
  const fail = (type: any) => ({ ok: false, httpCode: null, responseMs: null, finalUrl: "https://loja.com.br/", redirects: [], errorType: type, errorMessage: "falha" });

  test("rápido = online", () => assert.equal(classify([ok(300)], "https://loja.com.br", 3000).status, "online"));
  test("lento = instável", () => {
    const c = classify([ok(5000)], "https://loja.com.br", 3000);
    assert.equal(c.status, "unstable");
    assert.equal(c.errorType, "slow");
  });
  test("falha em todas as tentativas = offline", () => {
    const c = classify([fail("timeout"), fail("timeout"), fail("timeout")], "https://loja.com.br", 3000);
    assert.equal(c.status, "offline");
    assert.match(c.reason, /3 tentativas/);
  });
  test("erro 5xx confirmado = offline", () => {
    const c = classify([ok(100, { httpCode: 503, errorType: "http_5xx" })], "https://loja.com.br", 3000);
    assert.equal(c.status, "offline");
  });
  test("falhou e depois respondeu = instável (intermitente)", () => {
    const c = classify([fail("connection"), ok(200)], "https://loja.com.br", 3000);
    assert.equal(c.status, "unstable");
    assert.equal(c.errorType, "intermittent");
  });
  test("erro 4xx = instável", () => assert.equal(classify([ok(100, { httpCode: 404, errorType: "http_4xx" })], "https://loja.com.br", 3000).status, "unstable"));
  test("redireciona para outro domínio = instável", () => {
    const c = classify([ok(100, { redirects: ["https://golpe.com/"], finalUrl: "https://golpe.com/" })], "https://loja.com.br", 3000);
    assert.equal(c.errorType, "unexpected_redirect");
  });
  test("redireciona para www do mesmo domínio = online", () => {
    const c = classify([ok(100, { redirects: ["https://www.loja.com.br/"], finalUrl: "https://www.loja.com.br/" })], "https://loja.com.br", 3000);
    assert.equal(c.status, "online");
  });
});
