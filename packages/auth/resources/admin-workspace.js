'use strict';
(() => {
  const body = document.body;
  if (!body.classList.contains('admin-shell')) return;
  body.classList.add('admin-enhanced');
  const nav = document.querySelector('.admin-nav-links');
  const sidebar = document.querySelector('.admin-sidebar');
  let menu;
  if (nav && sidebar) {
    nav.id ||= 'corevia-admin-navigation';
    menu = document.createElement('button');
    menu.type = 'button';
    menu.className = 'admin-mobile-toggle';
    menu.textContent = 'Menu';
    menu.setAttribute('aria-controls', nav.id);
    menu.setAttribute('aria-expanded', 'false');
    sidebar.insertBefore(menu, nav);
    const closeMenu = () => {
      body.classList.remove('admin-nav-open');
      menu.setAttribute('aria-expanded', 'false');
    };
    menu.addEventListener('click', () => {
      const open = body.classList.toggle('admin-nav-open');
      menu.setAttribute('aria-expanded', String(open));
    });
    nav.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        closeMenu();
        menu.focus();
      }
    });
  }

  const approved = new WeakSet();
  let dialog, pending;
  const restoreFocus = () => {
    const submitter = pending?.submitter;
    pending = null;
    if (submitter?.isConnected) submitter.focus();
  };
  function confirmation() {
    if (dialog) return dialog;
    dialog = document.createElement('dialog');
    dialog.className = 'admin-confirmation';
    dialog.setAttribute('aria-labelledby', 'corevia-admin-confirm-title');
    dialog.setAttribute('aria-describedby', 'corevia-admin-confirm-message');
    const title = document.createElement('h2');
    title.id = 'corevia-admin-confirm-title';
    title.textContent = 'Confirm deletion';
    const message = document.createElement('p');
    message.id = 'corevia-admin-confirm-message';
    const actions = document.createElement('div');
    actions.className = 'form-actions';
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'button-secondary';
    cancel.textContent = 'Cancel';
    cancel.autofocus = true;
    cancel.addEventListener('click', () => dialog.close());
    const confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.className = 'dialog-danger';
    confirm.textContent = 'Delete';
    confirm.addEventListener('click', () => {
      const action = pending;
      if (!action) return;
      approved.add(action.form);
      dialog.close();
      if (action.submitter) action.form.requestSubmit(action.submitter);
      else action.form.requestSubmit();
    });
    actions.append(cancel, confirm);
    dialog.append(title, message, actions);
    dialog.addEventListener('close', restoreFocus);
    body.append(dialog);
    return dialog;
  }
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
    if (approved.has(form)) {
      approved.delete(form);
      return;
    }
    if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
      return;
    }
    event.preventDefault();
    const modal = confirmation();
    pending = { form, submitter: event.submitter };
    modal.querySelector('p').textContent = form.dataset.confirm;
    if (!modal.open) modal.showModal();
  });
})();
