AOS.init({ duration: 1000, once: false, mirror: false });

// Navbar scroll
window.addEventListener('scroll', () => {
    const navbar = document.getElementById('navbar');
    if (window.scrollY > 100) navbar.classList.add('scrolled');
    else navbar.classList.remove('scrolled');
});

// Throttled background change — image1 to image6, untouched
const bgSection = document.getElementById('bg-section');
const bgImages = [
    '../assets/images/landing/image1.jpg',
    '../assets/images/landing/image2.jpg',
    '../assets/images/landing/image3.jpg',
    '../assets/images/landing/image4.jpg',
    '../assets/images/landing/image5.jpg',
    '../assets/images/landing/image6.jpg'
];
let ticking = false;
window.addEventListener('scroll', () => {
    if (!ticking) {
        window.requestAnimationFrame(() => {
            const scrollY = window.scrollY;
            const vh = window.innerHeight;
            const index = Math.min(Math.floor(scrollY / vh), bgImages.length - 1);
            bgSection.style.backgroundImage = `url(${bgImages[index]})`;
            ticking = false;
        });
        ticking = true;
    }
});

// ----- SHOWCASE SLIDER (img1 → img10) -----
(function () {
    const showcase = document.getElementById('showcase');
    if (!showcase) return;

    const images = Array.from(showcase.querySelectorAll('.showcase-image'));
    if (images.length === 0) return;

    // All 10 effects in order, one per image slot
    const effects = [
        { name: 'fx-drop',     dur: 1100 },   // img1  — drops from above, bounces
        { name: 'fx-rise',     dur: 950  },   // img2  — rises from below
        { name: 'fx-left',     dur: 900  },   // img3  — flies in from left
        { name: 'fx-right',    dur: 900  },   // img4  — flies in from right
        { name: 'fx-zoom',     dur: 950  },   // img5  — punches in from center
        { name: 'fx-flip',     dur: 1000 },   // img6  — flips on Y axis
        { name: 'fx-blur',     dur: 1000 },   // img7  — materialises from blur
        { name: 'fx-rotate',   dur: 1000 },   // img8  — tilts and settles
        { name: 'fx-diagonal', dur: 950  },   // img9  — arrives from top-left
        { name: 'fx-fade',     dur: 800  },   // img10 — clean crossfade
    ];

    const INTERVAL = 3800;
    let current    = 0;
    let timer      = null;
    let busy       = false;

    // --- Dot indicators ---
    const dotsWrap = document.createElement('div');
    dotsWrap.className = 'showcase-dots';
    images.forEach((_, i) => {
        const dot = document.createElement('button');
        dot.className = 'showcase-dot' + (i === 0 ? ' active' : '');
        dot.setAttribute('aria-label', 'Slide ' + (i + 1));
        dot.addEventListener('click', () => { stopTimer(); goTo(i); startTimer(); });
        dotsWrap.appendChild(dot);
    });
    showcase.appendChild(dotsWrap);
    const dots = Array.from(dotsWrap.querySelectorAll('.showcase-dot'));

    // --- Core transition ---
    function goTo(next) {
        if (busy || next === current) return;
        busy = true;

        const outEl  = images[current];
        const inEl   = images[next];
        const effect = effects[next] || effects[0];

        // 1. Fade out the leaving image
        outEl.style.transition = 'opacity 0.38s ease';
        outEl.style.opacity    = '0';

        // 2. Prepare incoming image — invisible, no animation yet
        inEl.style.animation  = 'none';
        inEl.style.opacity    = '0';
        inEl.style.transform  = 'none';
        inEl.style.filter     = '';
        inEl.style.transition = 'none';
        inEl.classList.add('active');

        // 3. Single reflow, then fire animation
        void inEl.offsetWidth;
        inEl.style.animation = `${effect.name} ${effect.dur}ms cubic-bezier(0.22, 0.61, 0.36, 1) both`;

        // 4. Cleanup after animation finishes
        setTimeout(() => {
            outEl.classList.remove('active');
            outEl.style.transition = '';
            outEl.style.opacity    = '';

            // Lock incoming in final visible state, clear animation for next cycle
            inEl.style.animation  = 'none';
            inEl.style.opacity    = '1';
            inEl.style.transform  = 'none';
            inEl.style.filter     = '';
            inEl.style.transition = '';

            dots[current].classList.remove('active');
            dots[next].classList.add('active');

            current = next;
            busy    = false;
        }, effect.dur + 80);
    }

    function advance()    { goTo((current + 1) % images.length); }
    function startTimer() { timer = setInterval(advance, INTERVAL); }
    function stopTimer()  { clearInterval(timer); }

    // Pause on hover so user can linger on a slide
    showcase.addEventListener('mouseenter', stopTimer);
    showcase.addEventListener('mouseleave', startTimer);

    // Initialise: first image visible, rest hidden
    images.forEach((img, i) => {
        img.style.opacity = i === 0 ? '1' : '0';
        if (i === 0) img.classList.add('active');
    });

    startTimer();
})();