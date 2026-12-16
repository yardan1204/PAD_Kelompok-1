import { accountIdForLogin } from "./loginNames.js";

const roleAccounts = [
  {
    role: "mahasiswa",
    name: "Hasbi Nadhir Qashid",
    nim: "102012300079",
    email: "nadhirqashid@student.telkomuniversity.ac.id",
    hash: "1df2394a7a6549c7a3d1190d260ebc32b89f99e85b39c038d780c989de89990b",
  },
  {
    role: "dosen",
    name: "Ir. Rayinda Pramuditya Soesanto, S.T., M.T.",
    nim: "20910033",
    email: "raysoesanto@telkomuniversity.ac.id",
    hash: "eff0da480490cd38b36ef8e07e7dfcb3cf438cfba1afe592584663843e28e543",
  },
  {
    role: "admin",
    name: "Ekky Novriza Alam, S.Kom., M.T.",
    nim: "20920013",
    email: "ekkynovrizalam@telkomuniversity.ac.id",
    hash: "ff31a61b85ed31b5b38cd594607e000c4db55189248e14f06acd1cbb106ea72c",
  },
];

export function addRoleAccounts(data) {
  if (data.roleAccountsVersion >= 2) return data;
  const users = [...data.users];
  for (const { role, name, nim, email, hash } of roleAccounts) {
    const id = "demo-" + role;
    const index = users.findIndex(user => user.id === id);
    if (users.some(user => user.id !== id && user.email.toLowerCase() === email)) continue;
    if (index >= 0) {
      const previous = users[index];
      if (previous.email.toLowerCase() === role + "@campus.test")
        users[index] = { ...previous, name, nim, email };
    } else {
      users.push({ id, role, name, nim, email, hash, active: true, salt: "campus-demo-" + role });
    }
  }
  return { ...data, users, roleAccountsVersion: 2 };
}

export function findLoginAccount(users, username) {
  const email = username.toLowerCase();
  const exact = users.find(user => user.email.toLowerCase() === email);
  if (exact) return exact.active ? exact : undefined;

  const role = roleAccounts.find(item => email === item.role + "@campus.test")?.role;
  const id = accountIdForLogin(email) ?? (email === "superadmin.demo" ? "demo" : role && "demo-" + role);
  return users.find(user => user.id === id && user.active);
}
