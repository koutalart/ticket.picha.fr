import {t} from "@lingui/macro";
import {i18n} from "@lingui/core";
import {EventDraft} from "../../../../api/event-assistant.client.ts";

export type StepId = 'start' | 'upload' | 'title' | 'date' | 'venue' | 'description' | 'tickets' | 'organizer' | 'summary';

export interface TicketDraft {
    title: string;
    price: number | '';
    quantity: number | '';
}

export interface Occurrence {
    startDate: string;
    hasEndDate: boolean;
    endDate: string;
    venue: string;
    /** Prices can differ from one date to another (a VIP area in one venue only) */
    tickets: TicketDraft[];
    /** Set once the event for this date exists, so a retried publication never creates it twice */
    eventId?: number | string;
}

export interface Draft {
    title: string;
    category: string | null;
    occurrences: Occurrence[];
    description: string;
    name: string;
    organization: string;
    email: string;
    phone: string;
    filledByAi: boolean;
}

export const EMPTY_TICKET: TicketDraft = {title: '', price: '', quantity: ''};

export const EMPTY_OCCURRENCE: Occurrence = {startDate: '', hasEndDate: false, endDate: '', venue: '', tickets: [EMPTY_TICKET]};

export const EMPTY_DRAFT: Draft = {
    title: '',
    category: null,
    occurrences: [EMPTY_OCCURRENCE],
    description: '',
    name: '',
    organization: '',
    email: '',
    phone: '',
    filledByAi: false,
};

interface SavedState {
    step: StepId;
    draft: Draft;
    poster: string | null;
}

const STORAGE_KEY = 'picha:event-draft:v1';

export const loadSaved = (): SavedState | null => {
    if (typeof window === 'undefined') return null;
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) return null;
        const saved = JSON.parse(raw) as SavedState;
        if (!saved?.draft) return null;
        const draft = {...EMPTY_DRAFT, ...saved.draft};
        draft.occurrences = (draft.occurrences?.length ? draft.occurrences : [EMPTY_OCCURRENCE])
            .map((occurrence) => ({...EMPTY_OCCURRENCE, ...occurrence, tickets: occurrence.tickets?.length ? occurrence.tickets : [EMPTY_TICKET]}));
        return {...saved, draft};
    } catch {
        return null;
    }
};

export const save = (state: SavedState): boolean => {
    if (typeof window === 'undefined') return false;
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        return true;
    } catch {
        try {
            // The poster may not fit in the storage quota: keep at least the answers.
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify({...state, poster: null}));
            return true;
        } catch {
            return false;
        }
    }
};

export const clearSaved = () => {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.removeItem(STORAGE_KEY);
    } catch {
        // nothing to clear
    }
};

const POSTER_MAX_EDGE = 1800;

/**
 * Shrinks the poster in the browser: lighter to send over a mobile connection and small enough to keep in the draft.
 * Formats the browser cannot draw (HEIC on most browsers) are kept as they are.
 */
export const shrinkPoster = (file: File): Promise<string | null> => new Promise((resolve) => {
    if (typeof window === 'undefined') {
        resolve(null);
        return;
    }
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
        const scale = Math.min(1, POSTER_MAX_EDGE / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.width * scale);
        canvas.height = Math.round(image.height * scale);
        const context = canvas.getContext('2d');
        if (!context) {
            URL.revokeObjectURL(url);
            resolve(null);
            return;
        }
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        URL.revokeObjectURL(url);
        resolve(canvas.toDataURL('image/jpeg', 0.86));
    };
    image.onerror = () => {
        URL.revokeObjectURL(url);
        resolve(null);
    };
    image.src = url;
});

export const dataUrlToFile = (dataUrl: string, name = 'affiche.jpg'): File => {
    const [header, base64] = dataUrl.split(',');
    const mime = header.match(/data:(.*?);/)?.[1] ?? 'image/jpeg';
    const bytes = atob(base64);
    const buffer = new Uint8Array(bytes.length);
    for (let index = 0; index < bytes.length; index++) {
        buffer[index] = bytes.charCodeAt(index);
    }
    return new File([buffer], name, {type: mime});
};

export const fileToDataUrl = (file: File): Promise<string | null> => new Promise((resolve) => {
    const reader = new FileReader();
    reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : null);
    reader.onerror = () => resolve(null);
    reader.readAsDataURL(file);
});

export const draftFromPoster = (current: Draft, found: EventDraft): Draft => {
    const toTickets = (tickets: { title: string, price: number }[] | undefined, withQuantity: boolean): TicketDraft[] =>
        (tickets ?? []).map((ticket, index) => ({
            title: ticket.title,
            price: ticket.price,
            quantity: withQuantity && index === 0 && found.quantity ? found.quantity : '',
        }));
    const fallbackTickets = toTickets(found.tickets, true);

    const occurrences: Occurrence[] = (found.occurrences?.length ? found.occurrences : (
        found.start_date ? [{start_date: found.start_date, end_date: found.end_date, venue: found.venue, tickets: found.tickets}] : []
    )).map((occurrence) => {
        const tickets = toTickets(occurrence.tickets, true);
        return {
            startDate: occurrence.start_date,
            hasEndDate: !!occurrence.end_date,
            endDate: occurrence.end_date ?? '',
            venue: occurrence.venue ?? found.venue ?? '',
            tickets: tickets.length ? tickets : (fallbackTickets.length ? fallbackTickets : [EMPTY_TICKET]),
        };
    });

    return {
        ...current,
        title: found.title ?? current.title,
        category: found.category ?? current.category,
        occurrences: occurrences.length ? occurrences : current.occurrences.map((occurrence) => ({
            ...occurrence,
            tickets: fallbackTickets.length ? fallbackTickets : occurrence.tickets,
        })),
        description: found.description ?? current.description,
        filledByAi: true,
    };
};

const isValidDate = (value: string) => !!value && !Number.isNaN(new Date(value).getTime());

const formatDay = (value: string) => new Intl.DateTimeFormat(i18n.locale, {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
}).format(new Date(value));

const formatHour = (value: string) => {
    const date = new Date(value);
    if (i18n.locale.startsWith('fr')) {
        const minutes = date.getMinutes();
        return `${date.getHours()}h${minutes ? String(minutes).padStart(2, '0') : ''}`;
    }
    return new Intl.DateTimeFormat(i18n.locale, {hour: 'numeric', minute: '2-digit'}).format(date);
};

/** The poster often gives the day without the hour: the AI then sets midnight. */
export const hasNoHour = (value: string) => isValidDate(value) && value.slice(11, 16) === '00:00';

const capitalizeFirst = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

/** "Lundi 21 décembre 2026 à partir de 19h": only the first letter is upper case. */
export const describeOccurrence = (occurrence: Pick<Occurrence, 'startDate' | 'hasEndDate' | 'endDate'>): string => {
    const start = occurrence.startDate;
    const end = occurrence.hasEndDate ? occurrence.endDate : '';
    if (!isValidDate(start)) {
        return '';
    }
    if (!isValidDate(end)) {
        return hasNoHour(start)
            ? capitalizeFirst(formatDay(start))
            : capitalizeFirst(t`${formatDay(start)} from ${formatHour(start)}`);
    }
    if (start.slice(0, 10) === end.slice(0, 10)) {
        return capitalizeFirst(t`${formatDay(start)} from ${formatHour(start)} to ${formatHour(end)}`);
    }
    return capitalizeFirst(t`From ${formatDay(start)} at ${formatHour(start)} to ${formatDay(end)} at ${formatHour(end)}`);
};

export const formatPrice = (price: number | '') => {
    if (price === '' || Number(price) <= 0) {
        return t`Free`;
    }
    const value = Number(price);
    return new Intl.NumberFormat(i18n.locale, {
        style: 'currency', currency: 'EUR', minimumFractionDigits: Number.isInteger(value) ? 0 : 2, maximumFractionDigits: 2,
    }).format(value);
};

export const splitName = (name: string): { first_name: string, last_name: string | null } => {
    const parts = name.trim().split(/\s+/);
    return {first_name: parts[0] ?? '', last_name: parts.slice(1).join(' ') || null};
};

export const browserTimezone = () => {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || 'Indian/Mayotte';
    } catch {
        return 'Indian/Mayotte';
    }
};
