import {useEffect, useState} from "react";

const SLOW_CONNECTIONS = ['slow-2g', '2g'];
const IDLE_TIMEOUT_MS = 3000;
const PURCHASE_FALLBACK_MS = 6000;
const INTERACTION_EVENTS = ['pointerdown', 'keydown', 'scroll', 'touchstart'] as const;

const isPurchasePath = () => /[?&]acheter=/.test(window.location.search);

/**
 * The cover video only starts once the page has loaded and the browser is idle, so the purchase form and the
 * payment button are usable first. On a direct purchase link (?acheter=) it waits for the first interaction, or
 * a few seconds. It is never loaded when the visitor saves data or is on a slow network. The file is untouched.
 */
export const useDeferredCoverVideo = (videoUrl?: string | null): boolean => {
    const [allowed, setAllowed] = useState(false);

    useEffect(() => {
        if (!videoUrl) {
            return;
        }

        const connection = (navigator as Navigator & {
            connection?: { saveData?: boolean; effectiveType?: string };
        }).connection;
        if (connection?.saveData || SLOW_CONNECTIONS.includes(connection?.effectiveType ?? '')) {
            return;
        }

        const cleanups: Array<() => void> = [];
        let done = false;
        const start = () => {
            if (!done) {
                done = true;
                setAllowed(true);
            }
        };

        const whenIdle = () => {
            if (isPurchasePath()) {
                INTERACTION_EVENTS.forEach((name) => window.addEventListener(name, start, {once: true, passive: true}));
                const timer = window.setTimeout(start, PURCHASE_FALLBACK_MS);
                cleanups.push(() => {
                    INTERACTION_EVENTS.forEach((name) => window.removeEventListener(name, start));
                    window.clearTimeout(timer);
                });
                return;
            }
            if (typeof window.requestIdleCallback === 'function') {
                const id = window.requestIdleCallback(start, {timeout: IDLE_TIMEOUT_MS});
                cleanups.push(() => window.cancelIdleCallback(id));
                return;
            }
            const timer = window.setTimeout(start, 1500);
            cleanups.push(() => window.clearTimeout(timer));
        };

        if (document.readyState === 'complete') {
            whenIdle();
        } else {
            window.addEventListener('load', whenIdle, {once: true});
            cleanups.push(() => window.removeEventListener('load', whenIdle));
        }

        return () => cleanups.forEach((cleanup) => cleanup());
    }, [videoUrl]);

    return allowed;
};
