export const serverMode = import.meta.env.PROD || import.meta.env.VITE_SERVER_API === "1";

export async function api(path, body, options = {}) {
  const response = await fetch("/api/" + path, {
    method:body === undefined ? "GET" : "POST", credentials:"same-origin", cache:"no-store",
    ...(body !== undefined && { headers:{"Content-Type":"application/json"}, body:JSON.stringify(body) }),
    ...options,
  });
  if (!response.ok) {
    const error = new Error((await response.json().catch(() => ({}))).error || "Layanan Campus Space tidak tersedia.");
    error.status = response.status;
    throw error;
  }
  return options.blob ? response.blob() : response.json();
}
