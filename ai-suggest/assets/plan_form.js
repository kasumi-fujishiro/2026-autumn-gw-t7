// 計画づくりは Gemini の返事を待つので数十秒かかることがある。
// 待っている間に何度も押されて計画が重複しないよう、押したらボタンを止めて「作成中…」にする。
document.querySelectorAll('.plan-form').forEach((form) => {
  form.addEventListener('submit', (event) => {
    const confirmMessage = form.dataset.confirm;
    if (confirmMessage && !window.confirm(confirmMessage)) {
      event.preventDefault();
      return;
    }
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    button.textContent = '作成中…（数十秒かかることがあります）';
  });
});
