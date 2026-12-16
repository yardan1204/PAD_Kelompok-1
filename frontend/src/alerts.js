import Swal from "sweetalert2";
import "sweetalert2/dist/sweetalert2.min.css";

export function notify(text, icon = "success") {
  return Swal.fire({
    toast: true,
    position: "top-end",
    icon,
    text,
    timer: icon === "error" ? 5500 : 3200,
    timerProgressBar: true,
    showConfirmButton: false,
    showCloseButton: true,
  });
}

export async function confirmAction(
  titleText,
  text,
  confirmButtonText = "Hapus",
  icon = "warning",
) {
  const result = await Swal.fire({
    titleText,
    text,
    icon,
    showCancelButton: true,
    cancelButtonText: "Batal",
    confirmButtonText,
    focusCancel: true,
    reverseButtons: true,
    confirmButtonColor: "var(--cs-color-primary)",
  });
  return result.isConfirmed;
}

export async function askForDecisionNote(titleText, inputLabel) {
  const { isConfirmed, value } = await Swal.fire({
    titleText,
    input: "textarea",
    inputLabel,
    inputAttributes: { maxlength: "1000" },
    inputValidator: (value) => value.trim() ? undefined : "Isi catatan terlebih dahulu.",
    showCancelButton: true,
    cancelButtonText: "Batal",
    confirmButtonText: "Simpan keputusan",
    confirmButtonColor: "var(--cs-color-primary)",
  });
  return isConfirmed ? value.trim() : null;
}
