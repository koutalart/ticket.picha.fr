import {FormEvent, ReactNode, useEffect, useRef, useState} from "react";
import {t, Trans} from "@lingui/macro";
import {i18n} from "@lingui/core";
import {NavLink, useLocation, useSearchParams} from "react-router";
import {Button, Loader, NumberInput, Select, Textarea, TextInput} from "@mantine/core";
import {Dropzone, FileRejection} from "@mantine/dropzone";
import {useQuery} from "@tanstack/react-query";
import {
    IconArrowLeft,
    IconArrowRight,
    IconCalendarEvent,
    IconPencil,
    IconPlus,
    IconSparkles,
    IconUpload,
    IconWand,
    IconX
} from "@tabler/icons-react";
import {useGetMe} from "../../../../queries/useGetMe.ts";
import {useGetEventAssistantStatus} from "../../../../queries/useGetEventAssistantStatus.ts";
import {useReadEventPoster} from "../../../../mutations/useReadEventPoster.ts";
import {useImproveEventDescription} from "../../../../mutations/useImproveEventDescription.ts";
import {organizerClient} from "../../../../api/organizer.client.ts";
import {showError, showSuccess} from "../../../../utilites/notifications.tsx";
import {getClientLocale, SupportedLocales} from "../../../../locales.ts";
import {
    clearSaved,
    dataUrlToFile,
    describeOccurrence,
    Draft,
    draftFromPoster,
    EMPTY_DRAFT,
    EMPTY_OCCURRENCE,
    EMPTY_TICKET,
    fileToDataUrl,
    formatPrice,
    hasNoHour,
    loadSaved,
    Occurrence,
    save,
    shrinkPoster,
    StepId,
    TicketDraft,
} from "./draft.ts";
import {authenticate, AuthMode, createEvents, EmailAlreadyRegisteredError, firstValidationMessage, resolveOrganizerId} from "./publish.ts";
import {PublishModal} from "./PublishModal.tsx";
import classes from "./EventAssistant.module.scss";

type FieldErrors = Record<string, string>;

const POSTER_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];
const MAX_POSTER_SIZE = 8 * 1024 * 1024;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const EventAssistant = () => {
    const location = useLocation();
    const [searchParams] = useSearchParams();
    const meQuery = useGetMe();
    const isSignedIn = !!meQuery.data;
    const organizersQuery = useQuery({
        queryKey: ['eventAssistantOrganizers', meQuery.data?.id],
        queryFn: () => organizerClient.all(),
        enabled: isSignedIn,
        retry: false,
    });
    const statusQuery = useGetEventAssistantStatus();
    const readPoster = useReadEventPoster();
    const improveDescription = useImproveEventDescription();

    const organizers = organizersQuery.data?.data ?? [];
    const aiEnabled = statusQuery.data?.ai_enabled === true;
    const isPublicEntry = !location.pathname.startsWith('/manage');

    const [restored, setRestored] = useState(false);
    const [step, setStep] = useState<StepId>('start');
    const [draft, setDraft] = useState<Draft>(EMPTY_DRAFT);
    const [poster, setPoster] = useState<string | null>(null);
    const [returnToSummary, setReturnToSummary] = useState(false);
    const [errors, setErrors] = useState<FieldErrors>({});
    const [previousDescription, setPreviousDescription] = useState<string | null>(null);
    const [organizerId, setOrganizerId] = useState<string | null>(searchParams.get('organizer'));
    const [publishOpen, setPublishOpen] = useState(false);
    const [authMode, setAuthMode] = useState<AuthMode>('register');
    const [publishing, setPublishing] = useState(false);
    const [publishError, setPublishError] = useState<string | null>(null);
    const [authenticated, setAuthenticated] = useState(false);
    const [savedAt, setSavedAt] = useState<number | null>(null);
    const posterFile = useRef<File | null>(null);

    useEffect(() => {
        const saved = loadSaved();
        if (saved) {
            setDraft(saved.draft);
            setStep(saved.step);
            setPoster(saved.poster);
        }
        setRestored(true);
    }, []);

    useEffect(() => {
        if (!restored) return;
        if (save({step, draft, poster})) setSavedAt(Date.now());
    }, [restored, step, draft, poster]);

    useEffect(() => {
        if (!organizerId && organizers.length === 1) setOrganizerId(String(organizers[0].id));
    }, [organizers.length]);

    const needsOrganizerStep = !isSignedIn || organizers.length > 1;

    const flow: StepId[] = [
        'start',
        ...(poster || step === 'upload' ? ['upload' as StepId] : []),
        'title', 'date', 'venue', 'description', 'tickets',
        ...(needsOrganizerStep ? ['organizer' as StepId] : []),
        'summary',
    ];

    const update = (values: Partial<Draft>) => {
        setErrors({});
        setDraft((current) => ({...current, ...values}));
    };

    const updateOccurrence = (index: number, values: Partial<Occurrence>) => update({
        occurrences: draft.occurrences.map((item, position) => position === index ? {...item, ...values} : item),
    });

    const setTickets = (occurrenceIndex: number, tickets: TicketDraft[]) => updateOccurrence(occurrenceIndex, {tickets});

    const updateTicket = (occurrenceIndex: number, index: number, values: Partial<TicketDraft>) => setTickets(
        occurrenceIndex,
        draft.occurrences[occurrenceIndex].tickets.map((item, position) => position === index ? {...item, ...values} : item),
    );

    const goTo = (next: StepId) => {
        setErrors({});
        setStep(next);
        if (typeof window !== 'undefined') window.scrollTo({top: 0});
    };

    const validate = (current: StepId): FieldErrors => {
        const found: FieldErrors = {};
        if (current === 'title' && !draft.title.trim()) {
            found.title = t`Your event needs a name.`;
        }
        if (current === 'date') {
            draft.occurrences.forEach((occurrence, index) => {
                if (!occurrence.startDate) found[`start${index}`] = t`Tell us when it starts.`;
                if (occurrence.hasEndDate && occurrence.endDate && occurrence.endDate <= occurrence.startDate) {
                    found[`end${index}`] = t`The end has to come after the start.`;
                }
            });
        }
        if (current === 'tickets') {
            draft.occurrences.forEach((occurrence, occurrenceIndex) => occurrence.tickets.forEach((ticket, index) => {
                if (ticket.price === '') found[`price${occurrenceIndex}-${index}`] = t`Enter a price, 0 if it's free.`;
            }));
        }
        if (current === 'organizer') {
            if (isSignedIn) {
                if (!organizerId) found.organizerId = t`Choose who is organizing this event.`;
            } else {
                if (!draft.name.trim()) found.name = t`Tell us your name.`;
                if (!draft.organization.trim()) found.organization = t`Tell us the name of your organization.`;
                if (!EMAIL_PATTERN.test(draft.email.trim())) found.email = t`Enter a valid email address.`;
                if (draft.phone.replace(/\D/g, '').length < 6) found.phone = t`Enter a phone number we can reach you on.`;
            }
        }
        return found;
    };

    const next = () => {
        const found = validate(step);
        if (Object.keys(found).length) {
            setErrors(found);
            return;
        }
        if (returnToSummary) {
            setReturnToSummary(false);
            goTo('summary');
            return;
        }
        const position = flow.indexOf(step);
        goTo(flow[Math.min(position + 1, flow.length - 1)]);
    };

    const back = () => {
        if (returnToSummary) {
            setReturnToSummary(false);
            goTo('summary');
            return;
        }
        if (step === 'title') {
            goTo(poster ? 'upload' : 'start');
            return;
        }
        const position = flow.indexOf(step);
        goTo(flow[Math.max(position - 1, 0)]);
    };

    const edit = (target: StepId) => {
        setReturnToSummary(true);
        goTo(target);
    };

    const handlePoster = async (files: File[]) => {
        const file = files[0];
        if (!file) return;
        const shrunk = await shrinkPoster(file);
        const sent = shrunk ? dataUrlToFile(shrunk) : file;
        posterFile.current = sent;
        setPoster(shrunk ?? await fileToDataUrl(file));

        if (!aiEnabled) {
            goTo('title');
            return;
        }

        readPoster.mutate({poster: sent, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone}, {
            onSuccess: ({data}) => {
                setDraft((current) => draftFromPoster(current, data));
                goTo('title');
            },
            onError: () => {
                showError(t`We couldn't read your poster. It's kept as your cover: just fill in the details.`);
                goTo('title');
            },
        });
    };

    const rejectPoster = (rejections: FileRejection[]) => {
        const tooBig = rejections.some((rejection) => rejection.errors.some((item) => item.code === 'file-too-large'));
        setErrors({poster: tooBig ? t`This image is over 8 MB. Try a lighter one.` : t`We accept PNG and JPG images.`});
    };

    const handleImprove = () => {
        improveDescription.mutate({
            description: draft.description,
            title: draft.title || undefined,
            venue: [...new Set(draft.occurrences.map((item) => item.venue.trim()).filter(Boolean))].join(', ') || undefined,
        }, {
            onSuccess: ({data}) => {
                setPreviousDescription(draft.description);
                update({description: data.description});
            },
            onError: () => showError(t`The AI couldn't rewrite your text this time. Try again in a moment.`),
        });
    };

    const coverFile = () => posterFile.current ?? (poster ? dataUrlToFile(poster) : null);

    const publish = async (password?: string) => {
        setPublishError(null);
        setPublishing(true);
        try {
            if (!isSignedIn && !authenticated) {
                await authenticate(authMode, draft, password ?? '', getClientLocale() as SupportedLocales);
                setAuthenticated(true);
            }
            const organizer = await resolveOrganizerId(draft, isSignedIn ? organizerId : null);
            const {events, coverFailed} = await createEvents(draft, organizer, coverFile(), (index, event) => {
                setDraft((current) => ({
                    ...current,
                    occurrences: current.occurrences.map((item, position) => position === index ? {...item, eventId: event.id} : item),
                }));
            });
            clearSaved();
            setPublishOpen(false);
            if (coverFailed) {
                showError(t`Your event is online, but we couldn't add the poster. You can add it from the event settings.`);
            }
            const created = events.length || draft.occurrences.length;
            showSuccess(created > 1 ? t`Your ${created} events are created.` : t`Your event is created.`);
            const firstId = events[0]?.id ?? draft.occurrences[0]?.eventId;
            if (typeof window !== 'undefined') {
                // A full reload so the dashboard picks up the brand new session.
                window.location.href = firstId ? `/manage/event/${firstId}/getting-started?new_event=true` : '/manage/events';
            }
        } catch (error) {
            if (error instanceof EmailAlreadyRegisteredError) {
                setAuthMode('login');
                setPublishError(null);
            } else if ((error as { response?: { status?: number } })?.response?.status === 401) {
                setPublishError(authMode === 'login'
                    ? t`This password doesn't match this email.`
                    : t`We couldn't sign you in. Try again.`);
            } else {
                setPublishError(firstValidationMessage(error) ?? t`Something went wrong and your event wasn't published. Try again in a moment.`);
            }
        } finally {
            setPublishing(false);
        }
    };

    const startPublication = () => {
        if (isSignedIn) {
            publish();
        } else {
            setPublishError(null);
            setPublishOpen(true);
        }
    };

    const restart = () => {
        clearSaved();
        posterFile.current = null;
        setPoster(null);
        setDraft(EMPTY_DRAFT);
        setReturnToSummary(false);
        goTo('start');
    };

    const exitUrl = isSignedIn
        ? (organizerId ? `/manage/organizer/${organizerId}/dashboard` : '/manage/events')
        : '/';

    const footer = (primary?: ReactNode) => (
        <div className={classes.footer}>
            <button type="button" className={classes.backLink} onClick={back}>
                <IconArrowLeft size={18}/> {returnToSummary ? <Trans>Back to summary</Trans> : <Trans>Back</Trans>}
            </button>
            {primary ?? (
                <Button type="submit" size="lg" radius="xl" className={classes.primaryButton} rightSection={<IconArrowRight size={18}/>}>
                    <Trans>Continue</Trans>
                </Button>
            )}
        </div>
    );

    const inputClasses = {input: classes.input, label: classes.label};

    const renderStart = () => (
        <>
            <h1 className={classes.title}><Trans>Create your event.</Trans></h1>
            <p className={classes.subtitle}>
                {isSignedIn
                    ? <Trans>Choose how to start. Everything is saved automatically.</Trans>
                    : <Trans>Choose how to start. Everything is saved automatically, and you'll create your account when you publish.</Trans>}
            </p>
            <div className={classes.choices}>
                <button type="button" className={classes.choice} onClick={() => goTo('upload')}>
                    {aiEnabled && <span className={classes.badge}><IconSparkles size={14}/> <Trans>Recommended</Trans></span>}
                    <IconWand size={28} stroke={1.5}/>
                    <span className={classes.choiceTitle}><Trans>I have a poster</Trans></span>
                    <span className={classes.choiceText}>
                        {aiEnabled
                            ? <Trans>Upload your poster, the AI fills in everything. You check it step by step.</Trans>
                            : <Trans>Upload your poster, it will be the cover of your event.</Trans>}
                    </span>
                </button>
                <button type="button" className={classes.choice} onClick={() => {
                    posterFile.current = null;
                    setPoster(null);
                    goTo('title');
                }}>
                    <IconPencil size={28} stroke={1.5}/>
                    <span className={classes.choiceTitle}><Trans>I'll fill it in myself</Trans></span>
                    <span className={classes.choiceText}><Trans>A few simple questions, one at a time. No poster needed.</Trans></span>
                </button>
            </div>
        </>
    );

    const renderUpload = () => (
        <>
            <h1 className={classes.title}><Trans>Upload your poster.</Trans></h1>
            <p className={classes.subtitle}>
                {aiEnabled
                    ? <Trans>The AI reads the poster and fills in the form. You can check or change everything afterwards.</Trans>
                    : <Trans>It will be the cover of your event.</Trans>}
            </p>

            {readPoster.isPending ? (
                <div className={classes.reading}>
                    {poster && <img src={poster} alt="" className={classes.readingPreview}/>}
                    <div className={classes.readingText}>
                        <Loader size="sm"/>
                        <span><Trans>Reading your poster…</Trans></span>
                    </div>
                </div>
            ) : poster ? (
                <div className={classes.reading}>
                    <img src={poster} alt="" className={classes.readingPreview}/>
                    <button type="button" className={classes.smallLink} onClick={() => {
                        posterFile.current = null;
                        setPoster(null);
                    }}>
                        <IconX size={14}/> <Trans>Change the poster</Trans>
                    </button>
                </div>
            ) : (
                <Dropzone onDrop={handlePoster} onReject={rejectPoster} accept={POSTER_TYPES} maxSize={MAX_POSTER_SIZE}
                          multiple={false} className={classes.dropzone}>
                    <div className={classes.dropzoneInner}>
                        <IconUpload size={32} stroke={1.5} className={classes.dropzoneIcon}/>
                        <span className={classes.dropzoneTitle}><Trans>Drop your image here</Trans></span>
                        <span className={classes.dropzoneHint}><Trans>PNG, JPG, 8 MB max</Trans></span>
                        <span className={classes.fakeButton}><IconUpload size={16}/> <Trans>Choose a file</Trans></span>
                    </div>
                </Dropzone>
            )}

            {errors.poster && <p className={classes.error}>{errors.poster}</p>}

            {!readPoster.isPending && (
                poster ? footer() : (
                    <button type="button" className={classes.noPosterLink} onClick={() => goTo('title')}>
                        <IconArrowLeft size={16}/> <Trans>No poster, I'll fill it in</Trans>
                    </button>
                )
            )}
        </>
    );

    const renderTitle = () => (
        <>
            <h1 className={classes.title}><Trans>What's your event called?</Trans></h1>
            <p className={classes.subtitle}><Trans>The name people will see on the ticketing page.</Trans></p>
            <TextInput size="lg" radius="xl" classNames={inputClasses} value={draft.title} maxLength={150} autoFocus
                       placeholder={t`E.g. Open day at Mayotte la 1ère`} error={errors.title}
                       onChange={(event) => update({title: event.currentTarget.value})}/>
            {footer()}
        </>
    );

    const renderDate = () => (
        <>
            <h1 className={classes.title}><Trans>When is your event?</Trans></h1>
            <p className={classes.subtitle}>
                {draft.occurrences.length > 1
                    ? <Trans>One event will be created per date, each with its own venue.</Trans>
                    : <Trans>Start date and time.</Trans>}
            </p>
            <div className={classes.stack}>
                {draft.occurrences.map((occurrence, index) => (
                    <div key={index} className={classes.occurrence}>
                        <div className={classes.occurrenceRow}>
                            <TextInput type="datetime-local" size="lg" radius="xl" classNames={inputClasses} className={classes.grow}
                                       aria-label={t`Start date and time`} value={occurrence.startDate} error={errors[`start${index}`]}
                                       onChange={(event) => updateOccurrence(index, {startDate: event.currentTarget.value})}/>
                            {draft.occurrences.length > 1 && (
                                <button type="button" className={classes.clearButton} aria-label={t`Remove this date`}
                                        onClick={() => update({occurrences: draft.occurrences.filter((_, position) => position !== index)})}>
                                    <IconX size={18}/>
                                </button>
                            )}
                        </div>
                        {occurrence.startDate && (
                            <p className={classes.datePreview}><IconCalendarEvent size={16}/> {describeOccurrence(occurrence)}</p>
                        )}
                        {hasNoHour(occurrence.startDate) && (
                            <p className={classes.hourHint}><Trans>Add the start time if you know it.</Trans></p>
                        )}
                        {occurrence.hasEndDate ? (
                            <TextInput type="datetime-local" size="md" radius="xl" classNames={inputClasses} label={t`Ends`}
                                       value={occurrence.endDate} min={occurrence.startDate || undefined} error={errors[`end${index}`]}
                                       onChange={(event) => updateOccurrence(index, {endDate: event.currentTarget.value})}
                                       rightSection={
                                           <button type="button" className={classes.clearButton} aria-label={t`Remove the end time`}
                                                   onClick={() => updateOccurrence(index, {hasEndDate: false, endDate: ''})}>
                                               <IconX size={16}/>
                                           </button>
                                       }/>
                        ) : (
                            <button type="button" className={classes.smallLink} onClick={() => updateOccurrence(index, {hasEndDate: true})}>
                                <IconPlus size={14}/> <Trans>Add an end date</Trans>
                            </button>
                        )}
                    </div>
                ))}
                <button type="button" className={classes.addButton}
                        onClick={() => update({occurrences: [...draft.occurrences, {...EMPTY_OCCURRENCE, tickets: draft.occurrences[0]?.tickets ?? [EMPTY_TICKET]}]})}>
                    <IconPlus size={16}/> <Trans>Add another date</Trans>
                </button>
            </div>
            {footer()}
        </>
    );

    const renderVenue = () => (
        <>
            <h1 className={classes.title}><Trans>Where is it happening?</Trans></h1>
            <p className={classes.subtitle}><Trans>Venue and town. (Optional)</Trans></p>
            <div className={classes.stack}>
                {draft.occurrences.map((occurrence, index) => (
                    <TextInput key={index} size="lg" radius="xl" classNames={inputClasses} maxLength={255}
                               autoFocus={index === 0}
                               label={draft.occurrences.length > 1 ? describeOccurrence(occurrence) : undefined}
                               placeholder={t`E.g. Le 5/5, Mamoudzou`} value={occurrence.venue}
                               onChange={(event) => updateOccurrence(index, {venue: event.currentTarget.value})}/>
                ))}
            </div>
            {footer()}
        </>
    );

    const renderDescription = () => (
        <>
            <h1 className={classes.title}><Trans>Describe your event</Trans></h1>
            <p className={classes.subtitle}><Trans>Make people want to come in a few lines. (Optional)</Trans></p>
            <Textarea autosize minRows={4} maxRows={12} radius="lg" size="md" classNames={{input: classes.textarea}}
                      value={draft.description} maxLength={5000} aria-label={t`Description`}
                      placeholder={t`E.g. A night of shatta and afro with the best DJs of the island.`}
                      onChange={(event) => update({description: event.currentTarget.value})}/>
            {aiEnabled && (
                <div className={classes.aiRow}>
                    <span className={classes.aiHint}><Trans>The AI rewrites your text into a clear description that ranks well on Google.</Trans></span>
                    <div className={classes.aiActions}>
                        {previousDescription !== null && (
                            <button type="button" className={classes.smallLink} onClick={() => {
                                update({description: previousDescription});
                                setPreviousDescription(null);
                            }}>
                                <Trans>Go back to my text</Trans>
                            </button>
                        )}
                        <Button type="button" radius="xl" size="xs" className={classes.aiButton}
                                leftSection={<IconSparkles size={14}/>} loading={improveDescription.isPending}
                                disabled={draft.description.trim().length < 10} onClick={handleImprove}>
                            <Trans>Improve with AI</Trans>
                        </Button>
                    </div>
                </div>
            )}
            {footer()}
        </>
    );

    const renderTickets = () => (
        <>
            <h1 className={classes.title}><Trans>Price and quantity</Trans></h1>
            <p className={classes.subtitle}><Trans>Put 0 € for a free event.</Trans></p>
            <div className={classes.stack}>
                {draft.occurrences.map((occurrence, occurrenceIndex) => (
                    <div key={occurrenceIndex} className={classes.stack}>
                        {draft.occurrences.length > 1 && (
                            <h2 className={classes.groupTitle}>
                                {describeOccurrence(occurrence)}{occurrence.venue ? `, ${occurrence.venue}` : ''}
                            </h2>
                        )}
                        {occurrence.tickets.map((ticket, index) => (
                            <div key={index} className={classes.ticketRow}>
                                {occurrence.tickets.length > 1 && (
                                    <TextInput size="md" radius="xl" classNames={inputClasses} className={classes.ticketName}
                                               label={t`Ticket rate`} placeholder={t`E.g. Presale`} maxLength={100} value={ticket.title}
                                               onChange={(event) => updateTicket(occurrenceIndex, index, {title: event.currentTarget.value})}/>
                                )}
                                <NumberInput size="md" radius="xl" classNames={inputClasses} label={t`Price (€)`} min={0} hideControls
                                             decimalScale={2} decimalSeparator={i18n.locale.startsWith('fr') ? ',' : '.'}
                                             value={ticket.price} error={errors[`price${occurrenceIndex}-${index}`]}
                                             onChange={(value) => updateTicket(occurrenceIndex, index, {price: value === '' ? '' : Number(value)})}/>
                                <NumberInput size="md" radius="xl" classNames={inputClasses} label={t`Quantity`} min={1} hideControls
                                             allowDecimal={false} allowNegative={false} placeholder={t`Unlimited`} value={ticket.quantity}
                                             onChange={(value) => updateTicket(occurrenceIndex, index, {quantity: value === '' ? '' : Number(value)})}/>
                                {occurrence.tickets.length > 1 && (
                                    <button type="button" className={classes.clearButton} aria-label={t`Remove this rate`}
                                            onClick={() => setTickets(occurrenceIndex, occurrence.tickets.filter((_, position) => position !== index))}>
                                        <IconX size={18}/>
                                    </button>
                                )}
                            </div>
                        ))}
                        <button type="button" className={classes.addButton}
                                onClick={() => setTickets(occurrenceIndex, [...occurrence.tickets, EMPTY_TICKET])}>
                            <IconPlus size={16}/> <Trans>Add a rate (presale, at the door, VIP)</Trans>
                        </button>
                    </div>
                ))}
            </div>
            <p className={classes.fieldHint}>
                <Trans>This is the price of the ticket alone. PICHA fees are paid by the buyer, and the peace of mind option is added above 15 €.</Trans>
            </p>
            {footer()}
        </>
    );

    const renderOrganizer = () => (
        <>
            <h1 className={classes.title}><Trans>Who are you?</Trans></h1>
            {isSignedIn ? (
                <>
                    <p className={classes.subtitle}><Trans>Choose who is organizing this event.</Trans></p>
                    <Select size="lg" radius="xl" classNames={inputClasses} value={organizerId} error={errors.organizerId}
                            onChange={(value) => {
                                setErrors({});
                                setOrganizerId(value);
                            }}
                            data={organizers.map((item) => ({value: String(item.id), label: item.name}))}/>
                </>
            ) : (
                <>
                    <p className={classes.subtitle}><Trans>Used to create your account when you publish.</Trans></p>
                    <div className={classes.stack}>
                        <TextInput size="lg" radius="xl" classNames={inputClasses} label={t`Your name`} autoFocus
                                   autoComplete="name" value={draft.name} error={errors.name} maxLength={100}
                                   onChange={(event) => update({name: event.currentTarget.value})}/>
                        <TextInput size="lg" radius="xl" classNames={inputClasses} label={t`Name of the organization`}
                                   placeholder={t`E.g. Innocent Event, Le 5/5 Mamoudzou`} value={draft.organization}
                                   error={errors.organization} maxLength={100}
                                   onChange={(event) => update({organization: event.currentTarget.value})}/>
                        <TextInput size="lg" radius="xl" classNames={inputClasses} label={t`Email`} type="email"
                                   autoComplete="email" placeholder={t`you@example.com`} value={draft.email} error={errors.email}
                                   onChange={(event) => update({email: event.currentTarget.value})}/>
                        <TextInput size="lg" radius="xl" classNames={inputClasses} label={t`Phone`} type="tel"
                                   autoComplete="tel" placeholder="0639 12 34 56" value={draft.phone} error={errors.phone} maxLength={25}
                                   onChange={(event) => update({phone: event.currentTarget.value})}/>
                    </div>
                </>
            )}
            {footer()}
        </>
    );

    const summaryRow = (label: ReactNode, value: ReactNode, target: StepId) => (
        <div className={classes.summaryRow}>
            <div className={classes.summaryContent}>
                <span className={classes.summaryLabel}>{label}</span>
                <div className={classes.summaryValue}>{value}</div>
            </div>
            <button type="button" className={classes.smallLink} onClick={() => edit(target)}>
                <IconPencil size={14}/> <Trans>Edit</Trans>
            </button>
        </div>
    );

    const organizerName = organizers.find((item) => String(item.id) === organizerId)?.name;
    const several = draft.occurrences.length > 1;
    const hasPaidTickets = draft.occurrences.some((occurrence) => occurrence.tickets.some((ticket) => Number(ticket.price) > 0));

    const renderSummary = () => (
        <>
            <h1 className={classes.title}><Trans>All set.</Trans></h1>
            <p className={classes.subtitle}>
                {isSignedIn
                    ? <Trans>Check your event, then publish it.</Trans>
                    : <Trans>Check your event, then publish it. You'll create your account at the next step.</Trans>}
            </p>
            {poster && <img src={poster} alt="" className={classes.summaryPoster}/>}
            <div className={classes.summary}>
                {summaryRow(t`Title`, draft.title, 'title')}
                {summaryRow(several ? t`Dates` : t`Date`, draft.occurrences.map((occurrence, index) => (
                    <div key={index}>{describeOccurrence(occurrence)}</div>
                )), 'date')}
                {summaryRow(t`Venue`, draft.occurrences.some((item) => item.venue.trim())
                    ? draft.occurrences.map((occurrence, index) => (
                        <div key={index}>{several ? `${describeOccurrence(occurrence)} : ` : ''}{occurrence.venue || t`Not set`}</div>
                    ))
                    : <span className={classes.muted}><Trans>Not set</Trans></span>, 'venue')}
                {summaryRow(t`Description`, draft.description
                    ? <span className={classes.preLine}>{draft.description}</span>
                    : <span className={classes.muted}><Trans>Not set</Trans></span>, 'description')}
                {summaryRow(t`Tickets`, draft.occurrences.map((occurrence, occurrenceIndex) => (
                    <div key={occurrenceIndex} className={several ? classes.summaryGroup : undefined}>
                        {several && <div className={classes.muted}>{describeOccurrence(occurrence)}</div>}
                        {occurrence.tickets.map((ticket, index) => (
                            <div key={index}>
                                {[ticket.title || (Number(ticket.price) > 0 ? t`Ticket` : t`Free entry`), formatPrice(ticket.price),
                                    ticket.quantity === '' ? t`unlimited` : t`${ticket.quantity} places`].join(', ')}
                            </div>
                        ))}
                    </div>
                )), 'tickets')}
                {isSignedIn
                    ? (organizers.length > 1 && summaryRow(t`Organizer`, organizerName, 'organizer'))
                    : (
                        <>
                            {summaryRow(t`Organizer`, `${draft.name}, ${draft.organization}`, 'organizer')}
                            {summaryRow(t`Contact`, `${draft.email}, ${draft.phone}`, 'organizer')}
                        </>
                    )}
            </div>
            {several && (
                <p className={classes.fieldHint}><Trans>{draft.occurrences.length} events will be created, one per date.</Trans></p>
            )}
            {publishError && !publishOpen && <p className={classes.error}>{publishError}</p>}
            <Button type="button" size="lg" radius="xl" fullWidth className={classes.publishButton}
                    loading={publishing && !publishOpen} rightSection={<IconArrowRight size={18}/>} onClick={startPublication}>
                {several ? <Trans>Publish my events</Trans> : <Trans>Publish my event</Trans>}
            </Button>
            <p className={classes.publishHint}>
                {isSignedIn
                    ? <Trans>Your event goes online right away.</Trans>
                    : <Trans>When you publish, a PICHA Ticket account is created with the email you gave.</Trans>}
                {hasPaidTickets && (
                    <>
                        {' '}
                        <Trans>Paid tickets go on sale as soon as your Stripe account is connected.</Trans>
                    </>
                )}
            </p>
            <div className={classes.footer}>
                <button type="button" className={classes.backLink} onClick={back}>
                    <IconArrowLeft size={18}/> <Trans>Back</Trans>
                </button>
            </div>
        </>
    );

    const onSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (step !== 'summary' && step !== 'start') next();
    };

    return (
        <div className={classes.page}>
            <header className={classes.header}>
                {isSignedIn || !isPublicEntry ? (
                    <NavLink to={exitUrl} className={classes.backLink}>
                        <IconArrowLeft size={18}/> <Trans>Dashboard</Trans>
                    </NavLink>
                ) : (
                    <NavLink to="/auth/login" className={classes.backLink}>
                        <Trans>I already have an account</Trans>
                    </NavLink>
                )}
                <div className={classes.headerRight}>
                    {savedAt && step !== 'start' && <span className={classes.saved}><Trans>Draft saved</Trans></span>}
                    {step !== 'start' && (
                        <button type="button" className={classes.smallLink} onClick={restart}>
                            <Trans>Start over</Trans>
                        </button>
                    )}
                </div>
            </header>
            {step !== 'start' && (
                <div className={classes.progress}>
                    <div className={classes.progressBar} style={{width: `${Math.round((flow.indexOf(step) / (flow.length - 1)) * 100)}%`}}/>
                </div>
            )}
            <main className={classes.main}>
                <form key={step} className={step === 'start' ? classes.contentWide : classes.content} onSubmit={onSubmit} noValidate>
                    {step === 'start' && renderStart()}
                    {step === 'upload' && renderUpload()}
                    {step === 'title' && renderTitle()}
                    {step === 'date' && renderDate()}
                    {step === 'venue' && renderVenue()}
                    {step === 'description' && renderDescription()}
                    {step === 'tickets' && renderTickets()}
                    {step === 'organizer' && renderOrganizer()}
                    {step === 'summary' && renderSummary()}
                </form>
            </main>
            <PublishModal
                opened={publishOpen}
                email={draft.email}
                mode={authMode}
                loading={publishing}
                error={publishError}
                onClose={() => setPublishOpen(false)}
                onEditEmail={() => {
                    setPublishOpen(false);
                    setAuthMode('register');
                    edit('organizer');
                }}
                onSubmit={(password) => publish(password)}
            />
        </div>
    );
};

export default EventAssistant;
