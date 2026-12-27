import {useEffect, useState} from 'react';
import {NavLink, useNavigate, useParams} from "react-router";
import {Button, Menu, Skeleton, TextInput, UnstyledButton} from '@mantine/core';
import {useDebouncedValue} from "@mantine/hooks";
import {IconChevronDown, IconChevronRight, IconPlus, IconSearch} from '@tabler/icons-react';
import {plural, t, Trans} from '@lingui/macro';

import {useGetOrganizerStats} from "../../../../queries/useGetOrganizerStats.ts";
import {useGetEvents} from "../../../../queries/useGetEvents.ts";
import {useGetOrganizerOrders} from "../../../../queries/useGetOrganizerOrders.ts";
import {useGetOrganizer} from "../../../../queries/useGetOrganizer.ts";
import {useGetSmsUnreadCount} from "../../../../queries/useGetSmsUnreadCount.ts";
import {smsClient} from "../../../../api/sms.client.ts";
import {formatCurrency} from "../../../../utilites/currency.ts";
import {relativeDate} from "../../../../utilites/dates.ts";
import {formatNumber} from "../../../../utilites/helpers.ts";
import {getEventQueryFiltersWithParams} from "../../../../utilites/eventsPageFiltersHelper.ts";
import {currenciesMap} from "../../../../../data/currencies.ts";
import {Event, EventStatus, Order, QueryFilterOperator, QueryFilters} from '../../../../types';
import {OrganizerEventRow} from "./OrganizerEventRow.tsx";
import {QrLinksOverview} from "./QrLinksOverview.tsx";
import {OrganizerPayouts} from "./OrganizerPayouts.tsx";
import {isSectionEnabled} from "../../../../utilites/organizerSections.ts";
import classes from './OrganizerDashboard.module.scss';

type EventsTab = 'all' | 'upcoming' | 'ended' | 'drafts';

const eventFilters = (tab: EventsTab, organizerId: string | undefined, query: string): QueryFilters => {
    const base: QueryFilters = {
        perPage: 20,
        query: query || undefined,
        sortBy: 'start_date',
        sortDirection: tab === 'upcoming' ? 'asc' : 'desc',
    };

    if (tab === 'upcoming' || tab === 'ended') {
        return getEventQueryFiltersWithParams(base, tab, organizerId) as QueryFilters;
    }

    return {
        ...base,
        filterFields: {
            organizer_id: {operator: QueryFilterOperator.Equals, value: organizerId},
            status: tab === 'drafts'
                ? {operator: QueryFilterOperator.Equals, value: EventStatus.DRAFT}
                : {operator: QueryFilterOperator.NotEquals, value: EventStatus.ARCHIVED},
        },
    } as QueryFilters;
};

const TO_COLLECT_SECTION_ID = 'reservations-to-collect';

const toCollectFilters: QueryFilters = {
    perPage: 10,
    sortBy: 'created_at',
    sortDirection: 'desc',
    filterFields: {
        payment_status: {operator: QueryFilterOperator.Equals, value: 'AWAITING_OFFLINE_PAYMENT'},
        status: {operator: QueryFilterOperator.NotEquals, value: 'CANCELLED'},
    },
} as QueryFilters;

const ordersLabel = (orders: number) => plural(orders, {one: '# order', other: '# orders'});
const reservationsLabel = (reservations: number) => plural(reservations, {one: '# reservation', other: '# reservations'});

const OrderRow = ({order}: { order: Order }) => (
    <NavLink to={`/manage/event/${order.event_id}/orders#order-${order.id}`} className={classes.orderRow}>
        <div className={classes.orderWho}>
            <span className={classes.orderName}>{order.first_name} {order.last_name}</span>
            <span className={classes.orderMeta}>#{order.public_id} · {relativeDate(order.created_at)}</span>
        </div>
        <span className={classes.orderAmount}>{formatCurrency(order.total_gross, order.currency)}</span>
        <IconChevronRight size={18} className={classes.orderArrow}/>
    </NavLink>
);

export const OrganizerDashboard = () => {
    const {organizerId} = useParams<{ organizerId: string }>();
    const navigate = useNavigate();
    const {data: organizer} = useGetOrganizer(organizerId);
    const createEvent = () => navigate(`/manage/new-event?organizer=${organizerId}`);

    const [currency, setCurrency] = useState<string>(organizer?.currency || 'EUR');
    useEffect(() => {
        if (organizer?.currency) setCurrency(organizer.currency);
    }, [organizer?.currency]);

    const [tab, setTab] = useState<EventsTab>('all');
    const [search, setSearch] = useState('');
    const [debouncedSearch] = useDebouncedValue(search.trim(), 300);

    const statsQuery = useGetOrganizerStats(organizerId, currency);
    const stats = statsQuery.data;
    const currencies = currenciesMap.filter((item) => stats?.all_organizers_currencies?.includes(item.value));

    const eventsQuery = useGetEvents(eventFilters(tab, organizerId, debouncedSearch));
    const events = eventsQuery.data?.data ?? [];

    const ordersQuery = useGetOrganizerOrders(organizerId, {perPage: 6, sortBy: 'created_at', sortDirection: 'desc'});
    const orders = ordersQuery.data?.data ?? [];
    const ordersToCollect = useGetOrganizerOrders(organizerId, toCollectFilters).data?.data ?? [];

    const tabs: { value: EventsTab, label: string }[] = [
        {value: 'all', label: t({message: 'All', context: 'events tab'})},
        {value: 'upcoming', label: t`Upcoming`},
        {value: 'ended', label: t({message: 'Past', context: 'events tab'})},
        {value: 'drafts', label: t`Drafts`},
    ];

    const smsUnreadQuery = useGetSmsUnreadCount(organizerId);
    const smsUnread = smsUnreadQuery.isSuccess ? Number(smsUnreadQuery.data ?? 0) : null;

    const openFirstUnreadSms = async () => {
        const smsPath = `/manage/organizer/${organizerId}/sms`;
        try {
            const {data} = await smsClient.conversations(organizerId, {filter: 'unread', page: 1});
            const first = data?.[0];
            navigate(first ? `${smsPath}?conversation=${first.id}` : smsPath);
        } catch {
            navigate(smsPath);
        }
    };

    const awaitingPayment = Number(stats?.total_awaiting_payment ?? 0);
    const reservationsAwaiting = Number(stats?.orders_awaiting_payment ?? 0);
    const onlineSales = Number(stats?.online_organizer_sales ?? 0);
    const onsiteSales = Number(stats?.onsite_organizer_sales ?? 0);
    const salesBreakdown = onlineSales > 0 || onsiteSales > 0 ? [
        t`Online sales (paid out by Stripe): ${formatCurrency(onlineSales, currency)}`,
        t`On-site sales (already collected by you): ${formatCurrency(onsiteSales, currency)}`,
    ] : null;

    // Only free registrations so far: talk about registrations rather than sales.
    const onlyFreeRegistrations = !!stats && stats.total_orders > 0
        && Number(stats.total_gross_sales) === 0 && awaitingPayment === 0;

    const statItems = onlyFreeRegistrations ? [
        {label: t`Registered people`, value: formatNumber(stats.total_attendees_registered)},
        {label: t`Orders`, value: formatNumber(stats.total_orders)},
    ] : [
        {
            label: t`Your sales`,
            value: stats ? formatCurrency(stats.total_organizer_sales ?? stats.total_gross_sales, currency) : null,
            breakdown: salesBreakdown,
        },
        {
            label: t`Tickets sold`,
            value: stats ? formatNumber(stats.total_attendees_registered) : null,
            breakdown: stats ? [ordersLabel(Number(stats.total_orders))] : null,
        },
        {
            label: t`Reservations to collect`,
            value: stats ? formatCurrency(awaitingPayment, currency) : null,
            hint: reservationsAwaiting > 0 ? reservationsLabel(reservationsAwaiting) : null,
            onClick: ordersToCollect.length > 0
                ? () => document.getElementById(TO_COLLECT_SECTION_ID)?.scrollIntoView({behavior: 'smooth'})
                : undefined,
        },
    ];

    const smsStat = smsUnread !== null ? [{
        label: t`Unread messages`,
        value: formatNumber(smsUnread),
        highlight: smsUnread > 0,
        onClick: openFirstUnreadSms,
    }] : [];

    const platformBalanceDue = Number(stats?.platform_balance_due ?? 0);
    const balanceStat = platformBalanceDue > 0 ? [{
        label: t`Balance due to PICHA`,
        value: formatCurrency(platformBalanceDue, currency),
        hint: t`Withheld on your next sales`,
    }] : [];

    const allStatItems = [...statItems, ...balanceStat, ...smsStat];

    const searchInput = (className: string) => (
        <TextInput
            className={className}
            classNames={{input: classes.searchInput}}
            leftSection={<IconSearch size={18}/>}
            placeholder={t`Search an event…`}
            value={search}
            radius="md"
            size="md"
            onChange={(event) => setSearch(event.currentTarget.value)}
        />
    );

    return (
        <div className={classes.page}>
            <header className={classes.header}>
                <span className={classes.kicker}>{organizer?.name ?? <Trans>Your organization</Trans>}</span>
                <h1 className={classes.title}>{t({message: 'Overview', context: 'organizer home'})}</h1>
            </header>

            <section className={classes.stats}>
                {allStatItems.map((item) => {
                    const content = (
                        <>
                            <span className={classes.statLabel}>{item.label}</span>
                            {item.value === null
                                ? <Skeleton height={36} width={90} radius="sm"/>
                                : <span className={'highlight' in item && item.highlight ? `${classes.statValue} ${classes.statValueHighlight}` : classes.statValue}>{item.value}</span>}
                            {'hint' in item && item.hint && <span className={classes.statHint}>{item.hint}</span>}
                            {'breakdown' in item && item.breakdown && (
                                <span className={classes.statBreakdown}>
                                    {item.breakdown.map((line) => <span key={line}>{line}</span>)}
                                </span>
                            )}
                        </>
                    );

                    return 'onClick' in item && item.onClick ? (
                        <UnstyledButton key={item.label} className={`${classes.stat} ${classes.statLink}`} onClick={item.onClick}>
                            {content}
                        </UnstyledButton>
                    ) : (
                        <div key={item.label} className={classes.stat}>{content}</div>
                    );
                })}
                {currencies.length > 1 && (
                    <Menu position="bottom-end" withinPortal>
                        <Menu.Target>
                            <UnstyledButton className={classes.currencyButton}>
                                {currency} <IconChevronDown size={14}/>
                            </UnstyledButton>
                        </Menu.Target>
                        <Menu.Dropdown>
                            {currencies.map((item) => (
                                <Menu.Item key={item.value} onClick={() => setCurrency(item.value)}>
                                    {item.value} · {item.label}
                                </Menu.Item>
                            ))}
                        </Menu.Dropdown>
                    </Menu>
                )}
            </section>

            {ordersToCollect.length > 0 && (
                <section id={TO_COLLECT_SECTION_ID} className={classes.section}>
                    <div className={classes.sectionHead}>
                        <h2 className={classes.sectionTitle}><Trans>Reservations to collect</Trans></h2>
                    </div>
                    <div className={classes.orders}>
                        {ordersToCollect.map((order: Order) => <OrderRow key={order.id} order={order}/>)}
                    </div>
                </section>
            )}

            {organizerId && !onlyFreeRegistrations && <OrganizerPayouts organizerId={organizerId} currency={currency}/>}

            {organizerId && organizer && isSectionEnabled(organizer, 'qr-codes') && (
                <QrLinksOverview organizerId={organizerId}/>
            )}

            <section className={classes.section}>
                <div className={classes.sectionHead}>
                    <h2 className={classes.sectionTitle}><Trans>Your events</Trans></h2>
                    {searchInput(classes.searchDesktop)}
                    <Button className={classes.createMobile} radius="md" leftSection={<IconPlus size={18}/>}
                            onClick={createEvent}>
                        <Trans>Create</Trans>
                    </Button>
                </div>

                <div className={classes.tabs} role="tablist">
                    {tabs.map((item) => (
                        <button key={item.value} type="button" role="tab" aria-selected={tab === item.value}
                                className={tab === item.value ? classes.tabActive : classes.tab}
                                onClick={() => setTab(item.value)}>
                            {item.label}
                        </button>
                    ))}
                </div>

                {searchInput(classes.searchMobile)}

                {eventsQuery.isLoading && (
                    <div className={classes.list}>
                        {[...Array(2)].map((_, index) => <Skeleton key={index} height={130} radius="md"/>)}
                    </div>
                )}

                {!eventsQuery.isLoading && events.length > 0 && (
                    <div className={classes.list}>
                        {events.map((event: Event) => <OrganizerEventRow key={event.id} event={event}/>)}
                    </div>
                )}

                {!eventsQuery.isLoading && events.length === 0 && (
                    <div className={classes.empty}>
                        <p>
                            {debouncedSearch
                                ? <Trans>No event matches your search.</Trans>
                                : <Trans>No events here yet.</Trans>}
                        </p>
                        {!debouncedSearch && (
                            <Button variant="light" radius="md" leftSection={<IconPlus size={16}/>} onClick={createEvent}>
                                <Trans>Create Event</Trans>
                            </Button>
                        )}
                    </div>
                )}
            </section>

            <section className={classes.section}>
                <div className={classes.sectionHead}>
                    <h2 className={classes.sectionTitle}>
                        {onlyFreeRegistrations ? <Trans>Latest registrations</Trans> : <Trans>Latest orders</Trans>}
                    </h2>
                </div>

                {ordersQuery.isLoading && <Skeleton height={64} radius="md"/>}

                {!ordersQuery.isLoading && orders.length === 0 && (
                    <p className={classes.muted}><Trans>No orders yet.</Trans></p>
                )}

                {orders.length > 0 && (
                    <div className={classes.orders}>
                        {orders.map((order: Order) => <OrderRow key={order.id} order={order}/>)}
                    </div>
                )}
            </section>
        </div>
    );
};

export default OrganizerDashboard;
