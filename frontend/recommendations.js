(function () {
  document.querySelectorAll('.post-not-interested').forEach(function (button) {
    button.addEventListener('click', function () {
      var card = button.closest('.post-card');
      var body = new URLSearchParams({csrf: document.querySelector('input[name="csrf"]')?.value || '', post_id: button.dataset.postId});
      fetch('recommendation-actions.php', {method: 'POST', headers: {'Accept': 'application/json'}, body: body})
        .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
        .then(function () { card.remove(); var toast=document.createElement('div'); toast.className='feed-toast'; toast.textContent='Post hidden. Your feed will improve.'; document.body.appendChild(toast); setTimeout(function(){toast.remove();},5000); })
        .catch(function () { button.focus(); });
    });
  });
})();
