'use strict';
// Text from visitors is always inserted as text, never parsed as HTML.
const state = document.body.dataset;
const dialog = document.querySelector('#captchaUsernameDialog');
let authenticated = state.authenticated === '1';
let username = state.username;
function element(tag, text, className) {
  const node = document.createElement(tag);
  if (text !== undefined) node.textContent = text;
  if (className) node.className = className;
  return node;
}
async function request(url, fields) {
  const options = {credentials: 'same-origin', headers: {Accept: 'application/json'}};
  if (fields) {
    options.method = 'POST';
    options.body = new URLSearchParams({...fields, csrf: state.csrf});
  }
  const response = await fetch(url, options);
  if (!response.ok) {
    const error = new Error(await response.text());
    error.status = response.status;
    throw error;
  }
  return response.json();
}
const authForm = document.querySelector('#authForm');
const submitAuth = authForm.querySelector('[type=submit]');
const newCaptcha = document.querySelector('#newCaptcha');
function refreshCaptcha() {
  const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
  authForm.elements.challenge.value = id;
  authForm.elements.captcha.value = '';
  submitAuth.disabled = true;
  const image = document.querySelector('#captchaimg');
  image.onload = () => { submitAuth.disabled = false; };
  image.onerror = () => { dialog.querySelector('.error').textContent = 'Image unavailable. Click New image to retry.'; };
  image.src = state.base + '/captcha?challenge=' + id;
}
newCaptcha.addEventListener('click', refreshCaptcha);
function showAuth() {
  dialog.querySelector('[name=username]').value = username;
  dialog.querySelector('[name=captcha]').value = '';
  dialog.querySelector('.error').textContent = '';
  refreshCaptcha(); dialog.showModal();
}
function authInfo() {
  const target = document.querySelector('#authInfo');
  if (!target) return;
  target.replaceChildren();
  if (authenticated) target.append(element('span', `Commenting as ${username}`));
  else {
    const button = element('button', 'Authenticate to comment');
    button.type = 'button'; button.addEventListener('click', showAuth); target.append(button);
  }
}
document.querySelector('#cancelAuth').addEventListener('click', () => dialog.close());
authForm.addEventListener('submit', async event => {
  event.preventDefault();
  if (submitAuth.disabled) return;
  submitAuth.disabled = newCaptcha.disabled = true;
  try {
    const result = await request(`${state.base}/auth`, Object.fromEntries(new FormData(event.currentTarget)));
    authenticated = true; username = result.username; authInfo(); dialog.close();
  } catch (error) {
    dialog.querySelector('.error').textContent = error.message;
    if (error.status === 400) {
      authForm.elements.username.focus();
      submitAuth.disabled = false;
    } else {
      refreshCaptcha();
    }
  }
  finally { newCaptcha.disabled = false; }
});
async function loadComments(item) {
  const container = item.querySelector('.comments');
  container.hidden = false; container.replaceChildren();
  const status = element('p', 'Loading comments…', 'error'); status.setAttribute('role', 'status'); container.append(status);
  try {
    const comments = await request(`${item.dataset.url}?getComments=1`);
    status.textContent = '';
    for (const comment of comments) {
      const article = element('div', undefined, 'aComment');
      article.append(element('strong', comment.author), element('p', comment.text), element('small', new Date(comment.ts * 1000).toLocaleString()));
      container.append(article);
    }
    const form = element('form'); const input = element('textarea');
    input.name = 'text'; input.maxLength = 4000; input.required = true;
    input.setAttribute('aria-label', 'Comment');
    const button = element('button', 'Post comment'); button.type = 'submit';
    form.append(input, button); container.append(form);
    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (!authenticated) { showAuth(); return; }
      button.disabled = true;
      try { await request(item.dataset.url, {'addComment[text]': input.value}); await loadComments(item); }
      catch (error) { status.textContent = error.message; button.disabled = false; }
    });
  } catch (error) { status.textContent = error.message; }
}
document.querySelectorAll('.sectionItem').forEach(item => {
  item.querySelector('.showComments').addEventListener('click', () => {
    const comments = item.querySelector('.comments');
    if (!comments.hidden) comments.hidden = true;
    else loadComments(item);
  });
});
authInfo();
