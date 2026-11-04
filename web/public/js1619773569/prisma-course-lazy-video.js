/*
 * Course-detail videos only: load the YouTube iframe after a direct click.
 * Covers are local to WEB; no video iframe or YouTube thumbnail is requested
 * until the user plays. PACK/TASTET players are intentionally unchanged.
 */
(function () {
  'use strict';

  var selector = '[data-prisma-lazy-video]';

  function activate(container) {
    if (!container || container.querySelector('iframe')) return false;
    var videoId = container.getAttribute('data-youtube-id') || '';
    if (!/^[A-Za-z0-9_-]{11}$/.test(videoId)) return false;

    var frame = document.createElement('iframe');
    frame.className = 'position-absolute w-100 border-0';
    frame.title = 'Vídeo de presentació del curs';
    frame.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share';
    frame.setAttribute('allowfullscreen', '');
    frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    // Setting src is intentionally deferred until the user presses Play.
    frame.src = 'https://www.youtube-nocookie.com/embed/' + videoId + '?autoplay=1&rel=0';

    container.classList.add('player');
    container.appendChild(frame);
    frame.focus();
    return true;
  }

  function stopAll(root) {
    var scope = root && typeof root.querySelectorAll === 'function' ? root : document;
    var videos = scope.querySelectorAll(selector);
    for (var i = 0; i < videos.length; i++) {
      var container = videos[i];
      var frame = container.querySelector('iframe');
      if (frame) frame.remove(); // Removing the iframe stops playback.
      container.classList.remove('player');
    }
  }

  // AJAX inserts the course page later, so listen on document.
  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || typeof target.closest !== 'function') return;
    var poster = target.closest(
      selector + ' > .youtube-btn, ' +
      selector + ' > img, ' +
      selector + ' > .prisma-video-poster-fallback'
    );
    if (!poster) return;
    activate(poster.closest(selector));
  });

  window.PrismaCourseVideo = Object.freeze({stopAll: stopAll});
})();
