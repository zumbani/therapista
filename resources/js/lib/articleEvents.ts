import { sendJson } from '@/lib/request';

export type ReaderEvent =
    | 'share'
    | 'helpful'
    | 'not_helpful'
    | 'profile'
    | 'booking'
    | 'service'
    | 'other_profile';

const IDLE = 60_000;

/** Counts one visit to an article: that it was opened, how long it was read and what followed. */
export function followReader(articleId: number) {
    const url = `/articles/${articleId}/events`;
    const send = (body: Record<string, string | number>) =>
        void sendJson('POST', url, body, true).catch(() => undefined);

    // The browser keeps the first address it came from, also after moving around on this site.
    const landing = performance.getEntriesByType('navigation')[0]?.name;
    const isLanding =
        landing !== undefined &&
        new URL(landing).pathname === window.location.pathname;
    send({
        event: 'view',
        referrer: isLanding ? document.referrer : window.location.origin,
    });

    let seconds = 0;
    let active = Date.now();
    const wake = () => (active = Date.now());
    const timer = setInterval(() => {
        // A tab left open is not someone reading.
        if (!document.hidden && Date.now() - active < IDLE) {
            seconds++;
        }
    }, 1000);
    const flush = () => {
        if (seconds > 0) {
            send({ event: 'engagement', seconds: Math.min(seconds, 3600) });
            seconds = 0;
        }
    };
    const onHide = () => document.hidden && flush();
    const signs = ['scroll', 'pointermove', 'keydown'] as const;
    signs.forEach((sign) =>
        window.addEventListener(sign, wake, { passive: true }),
    );
    document.addEventListener('visibilitychange', onHide);

    return {
        track: (event: ReaderEvent) => send({ event }),
        stop() {
            flush();
            clearInterval(timer);
            signs.forEach((sign) => window.removeEventListener(sign, wake));
            document.removeEventListener('visibilitychange', onHide);
        },
    };
}
