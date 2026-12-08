export function initializeDialogs() {
 const initialDialog = document.querySelector('dialog[data-auto-open="true"]');
 if (initialDialog instanceof HTMLDialogElement) {
  initialDialog.showModal();
  const invalidField = initialDialog.querySelector('[aria-invalid="true"]');
  invalidField?.focus();
 }
 document.addEventListener('click', (event) => {
  const trigger = event.target.closest('[data-dialog-open], [data-dialog-close]');
  if (!trigger) return;
  const dialog = document.getElementById(trigger.dataset.dialogOpen || trigger.dataset.dialogClose);
  if (!(dialog instanceof HTMLDialogElement)) return;
  if (trigger.hasAttribute('data-dialog-open')) {
   const currentDialog = trigger.closest('dialog[open]');
   if (currentDialog && currentDialog !== dialog) currentDialog.close();
   if (!dialog.open) dialog.showModal();
  }
  else dialog.close();
 });
}
