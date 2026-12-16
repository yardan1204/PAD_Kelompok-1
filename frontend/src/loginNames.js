const accountIds = new Map([
  ["admin", "demo-admin"],
  ["superadmin", "demo"],
  ["mahasiswa", "demo-mahasiswa"],
  ["dosen", "demo-dosen"],
]);

export function accountIdForLogin(username) {
  return accountIds.get(username.trim().toLowerCase());
}
