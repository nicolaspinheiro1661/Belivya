/*
 * Belivya: reveal sections softly as they scroll into view. Content is
 * only hidden after this script runs (the "js-reveal" class); anything
 * already on screen or passed, and everything once the reader reaches the
 * end of the page, is revealed, so no content can stay invisible. People
 * who prefer reduced motion see everything immediately.
 */
const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (! prefersReducedMotion && 'IntersectionObserver' in window) {
    document.documentElement.classList.add('js-reveal');

    const reveal = (element) => element.classList.add('is-visible');

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                reveal(entry.target);
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0 });

    const pending = () => document.querySelectorAll('[data-reveal]:not(.is-visible)');

    const scan = () => {
        pending().forEach((element) => {
            // Elements above the fold or already scrolled past show at once.
            if (element.getBoundingClientRect().top < window.innerHeight) {
                reveal(element);
            } else {
                observer.observe(element);
            }
        });
    };

    const revealAllAtEnd = () => {
        if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 80) {
            pending().forEach(reveal);
        }
    };

    document.addEventListener('DOMContentLoaded', scan);
    document.addEventListener('livewire:navigated', scan);
    window.addEventListener('scroll', revealAllAtEnd, { passive: true });
    new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
}
