// Move focus to an element that takes none by itself (a section, the page content), without a
// scroll. The tabindex goes again on blur, so a later click on it does not take focus.
export const focusElement = (element: HTMLElement): void => {
    if (!element.hasAttribute('tabindex')) {
        element.setAttribute('tabindex', '-1');
        element.addEventListener('blur', () => element.removeAttribute('tabindex'), { once: true });
    }
    element.focus({ preventScroll: true });
};
