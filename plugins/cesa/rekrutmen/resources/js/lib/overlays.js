// SweetAlert popups render outside dialogs and drawers. Using one must not count as an
// outside interaction, or the dialog underneath would close in the middle of a confirmation.
export function ignoreAlertInteractions(event) {
  const target = event.detail?.originalEvent?.target ?? event.target;

  if (target instanceof Element && target.closest('.swal2-container')) {
    event.preventDefault();
  }
}
