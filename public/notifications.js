// asks for the content of the bell once a minute while the page is looked at
(function () {
    'use strict';

    var item = document.querySelector('.hg-notifications');
    if (!item) {
        return;
    }

    setInterval(function () {
        if (document.hidden || item.classList.contains('open')) {
            return;
        }
        fetch(item.dataset.url, {credentials: 'same-origin', redirect: 'manual', headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (response) {
                return response.ok ? response.text() : null;
            })
            .then(function (html) {
                if (null !== html && !item.classList.contains('open')) {
                    item.innerHTML = html;
                }
            })
            .catch(function () {});
    }, 60000);
})();
