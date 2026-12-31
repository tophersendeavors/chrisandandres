// Public newsletter endpoint. Only the server accesses subscriber records.
const origins = new Set([
  "https://veganlifetogether.com", "https://www.veganlifetogether.com",
  "https://chrisandandres.com", "https://www.chrisandandres.com",
]);
const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const emailPattern = /^[^@\s]+@[^@\s]+\.[^@\s]+$/;

Deno.serve(async (req: Request) => {
  const origin = req.headers.get("origin") || "";
  const headers = new Headers({
    "Content-Type": "application/json; charset=utf-8",
    "Cache-Control": "no-store",
    "Vary": "Origin",
  });
  if (origins.has(origin)) {
    headers.set("Access-Control-Allow-Origin", origin);
    headers.set("Access-Control-Allow-Methods", "POST, OPTIONS");
    headers.set("Access-Control-Allow-Headers", "Content-Type");
  }
  const reply = (status: number, body: Record<string, unknown>) =>
    new Response(JSON.stringify(body), { status, headers });

  if (!origins.has(origin)) return reply(403, { ok: false, error: "forbidden" });
  if (req.method === "OPTIONS") return new Response(null, { status: 204, headers });
  if (req.method !== "POST") return reply(405, { ok: false, error: "method_not_allowed" });

  try {
    const type = (req.headers.get("content-type") || "").split(";")[0].trim().toLowerCase();
    if (type !== "application/x-www-form-urlencoded" && type !== "application/json") {
      return reply(415, { ok: false, error: "unsupported_content_type" });
    }
    if (Number(req.headers.get("content-length") || 0) > 2048) {
      return reply(413, { ok: false, error: "request_too_large" });
    }
    // Enforce the same limit when Content-Length is absent.
    const reader = req.body?.getReader();
    if (!reader) return reply(400, { ok: false, error: "invalid_request" });
    const decoder = new TextDecoder();
    let raw = "", length = 0;
    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      length += value.byteLength;
      if (length > 2048) {
        await reader.cancel();
        return reply(413, { ok: false, error: "request_too_large" });
      }
      raw += decoder.decode(value, { stream: true });
    }
    raw += decoder.decode();
    let data: Record<string, unknown>;
    try {
      data = type === "application/json" ? JSON.parse(raw) : Object.fromEntries(new URLSearchParams(raw));
      if (!data || typeof data !== "object" || Array.isArray(data)) throw new Error("invalid");
    } catch {
      return reply(400, { ok: false, error: "invalid_request" });
    }
    const base = Deno.env.get("SUPABASE_URL");
    const serviceKey = Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");
    if (!base || !serviceKey) throw new Error("Missing backend configuration");
    const dbHeaders = {
      "apikey": serviceKey,
      "Authorization": "Bearer " + serviceKey,
      "Content-Type": "application/json",
    };

    if (data.action === "subscribe") {
      const email = typeof data.email === "string" ? data.email.trim().toLowerCase() : "";
      if (email.length > 254 || !emailPattern.test(email)) {
        return reply(400, { ok: false, error: "invalid_email" });
      }
      const response = await fetch(base + "/rest/v1/rpc/chrisandandres_upsert_subscriber", {
        method: "POST",
        headers: dbHeaders,
        body: JSON.stringify({ p_email: email, p_language: data.language === "es" ? "es" : "en" }),
      });
      if (!response.ok) throw new Error("Subscriber RPC failed: " + response.status);
      const result = await response.json();
      if (result?.ok !== true) throw new Error("Subscriber RPC rejected");
      return reply(200, { ok: true });
    }

    if (data.action === "unsubscribe") {
      const token = typeof data.token === "string" ? data.token : "";
      if (!uuid.test(token)) return reply(400, { ok: false, error: "invalid_token" });
      const now = new Date().toISOString();
      const response = await fetch(base + "/rest/v1/chrisandandres_subscribers?unsubscribe_token=eq." + encodeURIComponent(token), {
        method: "PATCH",
        headers: { ...dbHeaders, "Prefer": "return=minimal" },
        body: JSON.stringify({ status: "unsubscribed", unsubscribed_at: now, updated_at: now }),
      });
      if (!response.ok) throw new Error("Unsubscribe update failed: " + response.status);
      // Do not expose whether a particular token matched an existing subscriber.
      return reply(200, { ok: true });
    }

    return reply(400, { ok: false, error: "invalid_action" });
  } catch (error) {
    console.error("Newsletter request failed", error instanceof Error ? error.message : "Unknown error");
    return reply(503, { ok: false, error: "temporarily_unavailable" });
  }
});
