'use strict';

// Run from repository root: node web/tests/public_course_lazy_video_no_db.cjs
// No browser, MySQL, YouTube, network or third-party packages required.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const web = path.join(__dirname, '..');
const script = fs.readFileSync(path.join(web, 'public/js1619773569/prisma-course-lazy-video.js'), 'utf8');
const php = fs.readFileSync(path.join(web, 'app/Video.php'), 'utf8');
const info = fs.readFileSync(path.join(web, 'app/Info.php'), 'utf8');
const markup = fs.readFileSync(path.join(web, 'public/pagina_curs.php'), 'utf8');
const legacy = fs.readFileSync(path.join(web, 'public/js1619773569/mostrarCurs.min.js'), 'utf8');
const postLoad = fs.readFileSync(path.join(web, 'public/js1619773569/mostrarCursPostLoad.min.js'), 'utf8');

function makePlayer(id) {
  let activeFrame = null;
  const classes = new Set();
  const container = {
    getAttribute(name) { return name === 'data-youtube-id' ? id : null; },
    querySelector(sel) { return sel === 'iframe' ? activeFrame : null; },
    appendChild(frame) { activeFrame = frame; frame.remove = () => { activeFrame = null; }; },
    classList: {
      add(name) { classes.add(name); },
      remove(name) { classes.delete(name); },
      contains(name) { return classes.has(name); }
    },
    get frame() { return activeFrame; }
  };
  const trigger = {
    closest(selector) {
      if (selector.includes('youtube-btn') || selector === '[data-prisma-lazy-video]') return container;
      return null;
    }
  };
  return {container, trigger};
}

const valid = makePlayer('aBcD0123_-4');
const invalid = makePlayer('invalid<script>');
const players = [valid.container, invalid.container];
let click;
let created = 0;
let lastFrame = null;
const documentMock = {
  addEventListener(name, handler) {
    if (name === 'click') click = handler;
  },
  createElement(name) {
    assert.equal(name, 'iframe');
    created++;
    lastFrame = {
      attrs: {},
      setAttribute(key, value) { this.attrs[key] = value; },
      focus() { this.focused = true; }
    };
    return lastFrame;
  },
  querySelectorAll(selector) {
    assert.equal(selector, '[data-prisma-lazy-video]');
    return players;
  }
};
const windowMock = {};
vm.runInNewContext(script, {document: documentMock, window: windowMock}, {filename: 'prisma-course-lazy-video.js'});
assert.equal(created, 0, 'No YouTube iframe before click');
assert.equal(typeof click, 'function', 'Delegated click handler exists');
assert.equal(typeof windowMock.PrismaCourseVideo?.stopAll, 'function', 'stop function exposed');

click({target: valid.trigger});
assert.equal(created, 1, 'Click creates exactly one iframe');
assert.equal(valid.container.frame, lastFrame);
assert.equal(lastFrame.src, 'https://www.youtube-nocookie.com/embed/aBcD0123_-4?autoplay=1&rel=0');
assert.equal(lastFrame.attrs.allowfullscreen, '');
assert.equal(lastFrame.focused, true, 'Keyboard focus is transferred to player');
assert.equal(valid.container.classList.contains('player'), true, 'Poster hidden while playing');

click({target: valid.trigger});
assert.equal(created, 1, 'A second click never duplicates the iframe');
click({target: invalid.trigger});
assert.equal(created, 1, 'Malformed video ID never constructs a YouTube URL');

windowMock.PrismaCourseVideo.stopAll();
assert.equal(valid.container.frame, null, 'Stop removes the iframe rather than just muting');
assert.equal(valid.container.classList.contains('player'), false, 'Stop restores the poster state');
click({target: valid.trigger});
assert.equal(created, 2, 'Replaying creates the player only after another click');

assert.match(php, /if \(!\$carregaAlClic\)\s*\{\s*\$mostrar \.= \$this->__mostrarVideoIframe\(\);/);
assert.match(php, /data-prisma-lazy-video/);
assert.match(php, /prisma-video-poster-fallback/);
assert.match(php, /VIDEO_YOUTUBE_ID_INVALID/);
assert.match(info, /mostrarVideoInfo\(\$this->img_large, true, true\)/);
assert.equal((info.match(/mostrarVideoInfo\(null, false, true\)/g) || []).length, 2);
assert.match(markup, /prisma-course-lazy-video\.js\?ver=1/);
assert.match(legacy, /video-responsive:not\(\[data-prisma-lazy-video\]\)/);
assert.match(postLoad, /PrismaCourseVideo\.stopAll/);
assert.doesNotMatch(script, /src\s*=\s*['"]https:\/\/www\.youtube-nocookie\.com.*(?<!activate)/m);
// Every actual iframe src assignment in the deferred script lives inside activate().
assert.ok(script.indexOf('frame.src =') > script.indexOf('function activate('));
assert.ok(script.indexOf('frame.src =') < script.indexOf('function stopAll('));

console.log('WEB lazy video: no iframe before click, single playback, stop, replay and invalid ID: OK');
