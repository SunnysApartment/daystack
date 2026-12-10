// Retro interface sounds. Off by default; on only when localStorage['daystack.sound'] === 'on'.
// Nothing plays on page load (except a chime carried over from the save that led here), and the AudioContext is created lazily on the first sound.
const KEY = 'daystack.sound';
const enabled = () => {
    try {
        return localStorage.getItem(KEY) === 'on';
    } catch {
        return false;
    }
};

let ac;
const ctx = () => (ac = ac || new (window.AudioContext || window.webkitAudioContext)());

function tone(f, t0, dur, type = 'sine', vol = 0.2, f2) {
    const c = ctx(), t = c.currentTime + t0, o = c.createOscillator(), g = c.createGain();
    o.type = type;
    o.frequency.setValueAtTime(f, t);
    if (f2) o.frequency.exponentialRampToValueAtTime(f2, t + dur);
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(vol, t + 0.01);
    g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    o.connect(g).connect(c.destination);
    o.start(t);
    o.stop(t + dur + 0.05);
}

// Old desktop chimes: soft two-note chimes for good things, a low "bonk" for mistakes.
const chimes = {
    click: () => tone(1200, 0, 0.04, 'triangle', 0.12),
    publish: () => { tone(784, 0, 0.5, 'sine', 0.2); tone(1175, 0.16, 0.7, 'sine', 0.2); tone(1568, 0.32, 0.9, 'sine', 0.12); },
    comment: () => { tone(988, 0, 0.35, 'sine', 0.18); tone(1319, 0.12, 0.5, 'sine', 0.15); },
    like: () => tone(1319, 0, 0.3, 'sine', 0.15),
    error: () => tone(180, 0, 0.35, 'triangle', 0.3, 120),
};

window.daystackSound = (name) => {
    if (!enabled() || !chimes[name]) return;
    try {
        const c = ctx();
        if (c.state === 'suspended') c.resume();
        chimes[name]();
    } catch {
        // audio blocked or unsupported: stay silent
    }
};

// A save that redirects (create -> edit) starts leaving the page just before its sound arrives,
// which would cut the chime off. Carry it to the next page instead (played only if it loads within 5 s).
const PENDING = 'daystack.sound.pending';
let leavingAt = 0;
window.addEventListener('beforeunload', () => { leavingAt = Date.now(); });

// Livewire dispatches `sound` with {name}.
window.addEventListener('sound', (e) => {
    const name = e.detail?.name ?? e.detail?.[0]?.name ?? e.detail;
    if (Date.now() - leavingAt < 1000) {
        try {
            sessionStorage.setItem(PENDING, JSON.stringify({ name, at: Date.now() }));
            return;
        } catch {
            // storage blocked: play it here, cut short
        }
    }
    window.daystackSound(name);
});

function playPending() {
    try {
        const p = JSON.parse(sessionStorage.getItem(PENDING) || 'null');
        sessionStorage.removeItem(PENDING);
        if (p && Date.now() - p.at < 5000) window.daystackSound(p.name);
    } catch {
        // nothing pending
    }
}

function paint() {
    document.querySelectorAll('[data-sound-toggle]').forEach((b) => {
        // Keep icons: change only the innermost text-bearing element (the blog button has none).
        const label = [...b.querySelectorAll('*')].reverse().find((n) => n.children.length === 0 && n.textContent.trim()) || b;
        label.textContent = enabled() ? 'Sounds on' : 'Sounds off';
        b.setAttribute('aria-pressed', enabled() ? 'true' : 'false');
    });
}

document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-sound-toggle]');
    if (toggle) {
        e.preventDefault();
        try {
            localStorage.setItem(KEY, enabled() ? 'off' : 'on');
        } catch {
            // storage blocked: the switch stays off
        }
        paint();
        window.daystackSound('click'); // a user gesture, so audio may start; silent when just turned off
        return;
    }
});

// Some browsers (Safari above all) keep audio suspended after a page load until the person taps or types.
// Wake it on the first gesture, so a later chime from a server reply is heard.
const wake = () => { if (enabled() && ac && ac.state === 'suspended') ac.resume(); else if (enabled() && !ac) { try { ctx(); } catch { /* unsupported */ } } };
['pointerdown', 'keydown'].forEach((t) => document.addEventListener(t, wake, { capture: true, passive: true }));

document.addEventListener('DOMContentLoaded', () => { paint(); playPending(); });
document.addEventListener('livewire:navigated', paint);
