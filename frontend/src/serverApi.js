export const serverMode = import.meta.env.PROD || import.meta.env.VITE_SERVER_API === "1";
export const laravelMode = import.meta.env.MODE === "laravel";
export const routerBase = laravelMode ? "/campus" : "/";

export const appUrl = path => new URL(routerBase.replace(/\/$/, "") + path, location.origin).href;

export async function api(path, body, options = {}) {
  const headers = new Headers(options.headers);
  if (body !== undefined) headers.set("Content-Type","application/json");
  if (laravelMode) {
    headers.set("Accept","application/json");
    const cookie = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (cookie) headers.set("X-XSRF-TOKEN",decodeURIComponent(cookie[1]));
    else headers.set("X-CSRF-TOKEN",document.querySelector('meta[name="csrf-token"]')?.content ?? "");
  }
  const response = await fetch((laravelMode ? "/campus-api/" : "/api/") + path, {
    method:body === undefined ? "GET" : "POST", credentials:"same-origin", cache:"no-store",
    ...(body !== undefined && { body:JSON.stringify(body) }),
    ...options, headers,
  });
  if (!response.ok) {
    const payload = await response.json().catch(() => ({}));
    const error = new Error(payload.error || Object.values(payload.errors || {}).flat()[0] || payload.message || "Layanan Campus Space tidak tersedia.");
    error.status = response.status;
    throw error;
  }
  return options.blob ? response.blob() : response.json();
}
