/**
 * Vercel Serverless Function — bypass WAF sul dominio FTP.
 * Form POST → Resend → redirect a esg.rigamontisalumificio.it
 */

const SITE_URL = process.env.SITE_URL || "https://esg.rigamontisalumificio.it";
const MAIL_TO = process.env.MAIL_TO || "andrea@sinaxi.it";
const MAIL_FROM =
  process.env.MAIL_FROM || "ESG Rigamonti <info@richiestainfo.com>";
const MAIL_SUBJECT =
  process.env.MAIL_SUBJECT ||
  "ESG Rigamonti - Richiesta Report di Sostenibilità 2025";

function redirect(res, path) {
  res.statusCode = 303;
  res.setHeader("Location", `${SITE_URL}${path}`);
  res.end();
}

function readBody(req) {
  return new Promise((resolve, reject) => {
    if (req.body && typeof req.body === "object" && Object.keys(req.body).length) {
      resolve(req.body);
      return;
    }
    let data = "";
    req.on("data", (chunk) => {
      data += chunk;
    });
    req.on("end", () => {
      const ct = String(req.headers["content-type"] || "");
      if (ct.includes("application/json")) {
        try {
          resolve(JSON.parse(data || "{}"));
        } catch (e) {
          reject(e);
        }
        return;
      }
      const params = new URLSearchParams(data);
      const out = {};
      params.forEach((value, key) => {
        out[key] = value;
      });
      resolve(out);
    });
    req.on("error", reject);
  });
}

module.exports = async function handler(req, res) {
  if (req.method === "OPTIONS") {
    res.statusCode = 204;
    res.setHeader("Access-Control-Allow-Methods", "POST, OPTIONS");
    res.setHeader("Access-Control-Allow-Headers", "Content-Type");
    res.end();
    return;
  }

  if (req.method !== "POST") {
    res.statusCode = 405;
    res.setHeader("Content-Type", "application/json");
    res.end(JSON.stringify({ ok: false, error: "Metodo non consentito" }));
    return;
  }

  const apiKey = process.env.RESEND_API_KEY || "";
  if (!apiKey) {
    redirect(res, "/?errore=" + encodeURIComponent("Configurazione email assente") + "#report-title");
    return;
  }

  let data;
  try {
    data = await readBody(req);
  } catch (_) {
    redirect(res, "/?errore=" + encodeURIComponent("Dati non validi") + "#report-title");
    return;
  }

  // honeypot
  if (String(data.website || "").trim() !== "") {
    redirect(res, "/?inviato=1#report-title");
    return;
  }

  const nome = String(data.nome || "").trim();
  const cognome = String(data.cognome || "").trim();
  const email = String(data.email || "").trim();
  const privacy = data.privacy;
  const privacyOk =
    privacy === true || privacy === "1" || privacy === "on" || privacy === "true";

  if (!nome || !cognome || !email || !privacyOk) {
    redirect(
      res,
      "/?errore=" + encodeURIComponent("Compila tutti i campi obbligatori") + "#report-title"
    );
    return;
  }

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    redirect(res, "/?errore=" + encodeURIComponent("Email non valida") + "#report-title");
    return;
  }

  const when = new Date().toLocaleString("it-IT", { timeZone: "Europe/Rome" });
  const html = `
    <h2>Nuova richiesta Report di Sostenibilità 2025</h2>
    <p><strong>Nome:</strong> ${escapeHtml(nome)}</p>
    <p><strong>Cognome:</strong> ${escapeHtml(cognome)}</p>
    <p><strong>Email:</strong> <a href="mailto:${escapeHtml(email)}">${escapeHtml(email)}</a></p>
    <p><strong>Privacy:</strong> accettata</p>
    <p><strong>Data:</strong> ${escapeHtml(when)}</p>
  `;

  const text = `Nuova richiesta Report di Sostenibilità 2025

Nome: ${nome}
Cognome: ${cognome}
Email: ${email}
Privacy: accettata
Data: ${when}
`;

  try {
    const r = await fetch("https://api.resend.com/emails", {
      method: "POST",
      headers: {
        Authorization: `Bearer ${apiKey}`,
        "Content-Type": "application/json",
      },
      body: JSON.stringify({
        from: MAIL_FROM,
        to: [MAIL_TO],
        reply_to: email,
        subject: MAIL_SUBJECT,
        html,
        text,
      }),
    });

    const payload = await r.json().catch(() => ({}));
    if (!r.ok) {
      const msg =
        (payload && (payload.message || payload.error)) ||
        "Invio email non riuscito";
      redirect(
        res,
        "/?errore=" +
          encodeURIComponent(typeof msg === "string" ? msg : "Invio email non riuscito") +
          "#report-title"
      );
      return;
    }

    redirect(res, "/?inviato=1#report-title");
  } catch (_) {
    redirect(
      res,
      "/?errore=" + encodeURIComponent("Errore di connessione al servizio email") + "#report-title"
    );
  }
};

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}
