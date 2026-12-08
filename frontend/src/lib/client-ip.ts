import "server-only";

// Lets the API rate-limit per rider instead of per Vercel server. Only sent when a shared secret is set.
export function clientIpHeaders(source: Headers): Record<string, string> {
  const secret = process.env.INTERNAL_API_SECRET;
  const ip = source.get("x-forwarded-for")?.split(",")[0]?.trim() || source.get("x-real-ip")?.trim();

  if (!secret || !ip) {
    return {};
  }

  return { "X-Internal-Key": secret, "X-Client-IP": ip };
}
