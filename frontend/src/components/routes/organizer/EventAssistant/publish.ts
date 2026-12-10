import {t} from "@lingui/macro";
import {authClient} from "../../../../api/auth.client.ts";
import {organizerClient} from "../../../../api/organizer.client.ts";
import {eventAssistantClient} from "../../../../api/event-assistant.client.ts";
import {imageClient} from "../../../../api/image.client.ts";
import {Event, IdParam} from "../../../../types.ts";
import {SupportedLocales} from "../../../../locales.ts";
import {browserTimezone, Draft, splitName} from "./draft.ts";

export class EmailAlreadyRegisteredError extends Error {
}

export type AuthMode = 'register' | 'login';

const toApiDate = (value: string) => value.replace('T', ' ');

const validationErrors = (error: unknown): Record<string, string[]> | null => {
    const response = (error as { response?: { status?: number, data?: { errors?: Record<string, string[]> } } })?.response;
    return response?.status === 422 ? response.data?.errors ?? null : null;
};

export const firstValidationMessage = (error: unknown): string | null => {
    const errors = validationErrors(error);
    if (!errors) return null;
    const first = Object.values(errors)[0];
    return Array.isArray(first) ? first[0] : null;
};

export const authenticate = async (mode: AuthMode, draft: Draft, password: string, locale: SupportedLocales) => {
    if (mode === 'register') {
        try {
            await authClient.register({
                ...splitName(draft.name),
                email: draft.email.trim(),
                password,
                password_confirmation: password,
                timezone: browserTimezone(),
                currency_code: 'EUR',
                locale,
            } as never);
            return;
        } catch (error) {
            if (validationErrors(error)?.email_already_registered) {
                throw new EmailAlreadyRegisteredError();
            }
            throw error;
        }
    }

    const login = await authClient.login({email: draft.email.trim(), password} as never);
    if (!login.token && login.accounts?.length) {
        await authClient.login({email: draft.email.trim(), password, account_id: login.accounts[0].id} as never);
    }
};

/**
 * Uses the organizer picked by a signed in user, else the account's organizer matching the name given,
 * else creates it from the "Who are you?" answers.
 */
export const resolveOrganizerId = async (draft: Draft, chosenId: string | null): Promise<IdParam> => {
    if (chosenId) return chosenId;
    const {data: organizers} = await organizerClient.all();
    const wanted = draft.organization.trim().toLowerCase();
    const existing = organizers.find((item) => item.name?.trim().toLowerCase() === wanted) ?? organizers[0];
    if (existing?.id) return existing.id;

    const {data: created} = await organizerClient.create({
        name: draft.organization.trim() || draft.name.trim(),
        email: draft.email.trim(),
        phone: draft.phone.trim() || undefined,
        timezone: browserTimezone(),
        currency: 'EUR',
    });
    return created.id as IdParam;
};

/**
 * One event per date (a tour poster gives several), each with its own venue, the same poster and tickets.
 * Dates already created in an earlier attempt are skipped.
 */
export const createEvents = async (
    draft: Draft,
    organizerId: IdParam,
    cover: File | null,
    onCreated: (index: number, event: Event) => void,
): Promise<{ events: Event[], coverFailed: boolean }> => {
    const events: Event[] = [];
    let coverFailed = false;

    for (const [index, occurrence] of draft.occurrences.entries()) {
        if (occurrence.eventId) continue;

        const {data: event} = await eventAssistantClient.create({
            organizer_id: organizerId,
            title: draft.title.trim(),
            category: draft.category,
            start_date: toApiDate(occurrence.startDate),
            end_date: occurrence.hasEndDate && occurrence.endDate ? toApiDate(occurrence.endDate) : null,
            venue: occurrence.venue.trim() || null,
            description: draft.description.trim() || null,
            tickets: occurrence.tickets.map((ticket) => ({
                title: ticket.title.trim() || (Number(ticket.price) > 0 ? t`Ticket` : t`Free entry`),
                price: ticket.price === '' ? 0 : Number(ticket.price),
                quantity: ticket.quantity === '' ? null : Number(ticket.quantity),
            })),
            publish: true,
        });
        onCreated(index, event);
        events.push(event);

        if (cover) {
            try {
                await imageClient.uploadImage(cover, 'EVENT_COVER', event.id);
            } catch {
                coverFailed = true;
            }
        }
    }

    return {events, coverFailed};
};
