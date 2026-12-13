// Same rules as QrLinkShortIdGenerator (backend) and src/ssr/shortLinkWord.js.
const RESERVED_SHORT_LINK_WORDS = new Set<string>([ 'accept-invitation', 'account', 'accounts', 'admin', 'affiliates', 'api', 'app', 'apple-touch-icon', 'assets', 'attendees', 'attribution', 'auth', 'blank-slate', 'box-office', 'calendrier', 'capacity-assignments', 'cas-clients', 'cgv', 'check-in', 'checkout', 'configurations', 'contact', 'contacts', 'dashboard', 'digit', 'event', 'event-defaults', 'events', 'failed-jobs', 'favicon', 'festival', 'fidelite', 'forgot-password', 'getting-started', 'health', 'help', 'homepage-designer', 'images', 'kiosk', 'lecture', 'legal', 'login', 'logos', 'logout', 'manage', 'manifest-icons', 'mentions-legales', 'messages', 'my-tickets', 'no-event', 'null', 'order', 'orders', 'organizer', 'organizer-homepage-designer', 'pages', 'payment', 'picha', 'privacy', 'product', 'products', 'profile', 'promo-codes', 'public', 'publications', 'qr-codes', 'questions', 'refund-approval', 'register', 'report', 'reports', 'reset-password', 'robots', 'select-event', 'sell', 'settings', 'sitemap', 'sms', 'sold-out-waitlist', 'sounds', 'static', 'storage', 'subscribers', 'support', 'taxes-and-fees', 'terms', 'ticket-designer', 'undefined', 'users', 'venue', 'webhooks', 'welcome', 'widget', 'widget-test', 'www', 'emargement-numerique', 'impression-badges-evenement', 'controle-acces-qr-code', 'logiciel-evenement-collectivites', 'location-materiel-evenementiel', ]);

const SHORT_LINK_WORD = /^[a-z0-9](?:[a-z0-9-]{1,30}[a-z0-9])$/;

export const isShortLinkWord = (word: string | null | undefined): word is string => typeof word === 'string'
    && SHORT_LINK_WORD.test(word)
    && !word.includes('--')
    && !RESERVED_SHORT_LINK_WORDS.has(word);

export const SHORT_LINK_CODE = /^[a-z0-9-]{3,32}$/;

export const shortLinkWordFrom = (text: string): string => text
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 32)
    .replace(/-+$/, '');
