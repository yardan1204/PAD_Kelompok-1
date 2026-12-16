import { api, serverMode } from "./serverApi.js";

async function useDocumentStore(mode, action) {
  const db = await new Promise((resolve, reject) => {
    const request = indexedDB.open("campus-space-documents", 1);
    request.onupgradeneeded = () => request.result.createObjectStore("documents");
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
  try {
    return await new Promise((resolve, reject) => {
      const transaction = db.transaction("documents", mode);
      const request = action(transaction.objectStore("documents"));
      transaction.oncomplete = () => resolve(request.result);
      transaction.onabort = () => reject(transaction.error);
    });
  } finally {
    db.close();
  }
}

export async function storeBookingLetter(file) {
  const signature = await file.slice(0, 5).text();
  if (signature !== "%PDF-" || file.size > 10 * 1024 * 1024)
    throw new Error("Unggah satu surat PDF dengan ukuran maksimal 10 MB.");
  const key = crypto.randomUUID();
  await useDocumentStore("readwrite", (store) =>
    store.put(new Blob([file], { type: "application/pdf" }), key),
  );
  return { key, name: file.name };
}

export function readBookingLetter(key) {
  if (serverMode) return api("documents/" + encodeURIComponent(key), undefined, {blob:true});
  return useDocumentStore("readonly", (store) => store.get(key));
}

export function removeBookingLetter(key) {
  if (serverMode) return api("documents/" + encodeURIComponent(key), undefined, {method:"DELETE"});
  return useDocumentStore("readwrite", (store) => store.delete(key));
}
