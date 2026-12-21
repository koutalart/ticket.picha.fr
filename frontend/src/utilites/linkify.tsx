import {ReactNode} from 'react';

// Full URLs, and bare domains such as innocent976.yt or ticket.picha.fr/q/abc.
const LINK = /\b((?:https?:\/\/)[^\s<>"']+|(?:[a-z0-9-]+\.)+[a-z]{2,24}(?:\/[^\s<>"']*)?)/gi;
const TRAILING = /[.,;:!?)\]»'"]+$/;
const FILE_LIKE = /\.(?:png|jpe?g|gif|pdf|txt|docx?|xlsx?)$/i;

/**
 * Turns the links of a chat message into clickable links (new tab). The rest of the text is left as is.
 */
export const linkify = (text: string): ReactNode[] => {
    const parts: ReactNode[] = [];
    let last = 0;
    for (const match of text.matchAll(LINK)) {
        const start = match.index ?? 0;
        let raw = match[0];
        const trailing = raw.match(TRAILING)?.[0] ?? '';
        raw = raw.slice(0, raw.length - trailing.length);
        const before = start > 0 ? text[start - 1] : '';
        if (!raw || before === '@' || (!/^https?:\/\//i.test(raw) && (FILE_LIKE.test(raw) || /^\d/.test(raw)))) {
            continue;
        }
        if (start > last) {
            parts.push(text.slice(last, start));
        }
        const href = /^https?:\/\//i.test(raw) ? raw.replace(/^https?/i, scheme => scheme.toLowerCase()) : `https://${raw}`;
        parts.push(<a key={start} href={href} target="_blank" rel="noopener noreferrer">{raw}</a>);
        last = start + raw.length;
    }
    if (last < text.length) {
        parts.push(text.slice(last));
    }
    return parts;
};
