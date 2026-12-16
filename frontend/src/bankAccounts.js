export const bankFields = [
  { key: "bankAccountHolder", label: "Nama Pemilik Rekening" },
  { key: "bankName", label: "Nama Bank" },
  {
    key: "bankAccountNumber",
    label: "Nomor Rekening",
    inputMode: "numeric",
    pattern: "[0-9]+",
    maxLength: 34,
  },
];

export const bankStatusLabels = {
  unverified: "Belum Terverifikasi",
  verified: "Terverifikasi",
  action_required: "Butuh Tindakan",
};

export function bankStatus(account) {
  const filled = bankFields.filter(({ key }) => account[key]?.trim()).length;
  if (
    account.bankVerification === "action_required" ||
    (filled > 0 && filled < bankFields.length)
  )
    return "action_required";
  return filled === bankFields.length && account.bankVerification === "verified"
    ? "verified"
    : "unverified";
}
