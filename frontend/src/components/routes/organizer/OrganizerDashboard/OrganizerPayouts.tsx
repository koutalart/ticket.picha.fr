import {Skeleton} from '@mantine/core';
import {plural, t, Trans} from '@lingui/macro';

import {useGetOrganizerPayoutsSummary} from "../../../../queries/useGetOrganizerPayoutsSummary.ts";
import {formatCurrency} from "../../../../utilites/currency.ts";
import {formatDateWithLocale} from "../../../../utilites/dates.ts";
import {OrganizerPayoutsSummary} from '../../../../types';
import classes from './OrganizerDashboard.module.scss';

const weekdayLabel = (day: string | null): string | null => {
    const days: Record<string, string> = {
        monday: t`Monday`,
        tuesday: t`Tuesday`,
        wednesday: t`Wednesday`,
        thursday: t`Thursday`,
        friday: t`Friday`,
        saturday: t`Saturday`,
        sunday: t`Sunday`,
    };

    return day ? days[day] ?? null : null;
};

const payoutRhythm = (summary: OrganizerPayoutsSummary): string | null => {
    const delay = summary.payout_delay_days;

    if (summary.payout_interval === 'manual') {
        return t`Stripe pays out when you ask for it from your Stripe account.`;
    }

    if (delay === null) {
        return null;
    }

    const weekday = weekdayLabel(summary.payout_weekly_anchor);
    if (summary.payout_interval === 'weekly' && weekday) {
        return plural(delay, {
            one: `Stripe pays out every ${weekday} the sales paid at least # day before.`,
            other: `Stripe pays out every ${weekday} the sales paid at least # days before.`,
        });
    }

    const monthDay = summary.payout_monthly_anchor;
    if (summary.payout_interval === 'monthly' && monthDay) {
        return plural(delay, {
            one: `Stripe pays out on day ${monthDay} of each month the sales paid at least # day before.`,
            other: `Stripe pays out on day ${monthDay} of each month the sales paid at least # days before.`,
        });
    }

    return plural(delay, {
        one: 'Stripe pays out each sale # day after the payment.',
        other: 'Stripe pays out each sale # days after the payment.',
    });
};

const dayLabel = (date: string) => formatDateWithLocale(date, 'chartDate', 'UTC');

export const OrganizerPayouts = ({organizerId, currency}: { organizerId: string, currency: string }) => {
    const summaryQuery = useGetOrganizerPayoutsSummary(organizerId, currency);
    const summary = summaryQuery.data;

    if (summaryQuery.isError || summary?.status === 'not_connected') {
        return null;
    }

    const title = (
        <div className={classes.sectionHead}>
            <h2 className={classes.sectionTitle}><Trans>To receive on your account</Trans></h2>
        </div>
    );

    if (summaryQuery.isLoading || !summary) {
        return (
            <section className={classes.section}>
                {title}
                <Skeleton height={90} radius="md"/>
            </section>
        );
    }

    if (summary.status === 'unavailable') {
        return (
            <section className={classes.section}>
                {title}
                <p className={classes.muted}>
                    <Trans>Stripe information is unavailable for the moment. Try again in a few minutes.</Trans>
                </p>
            </section>
        );
    }

    const money = (amount: number) => formatCurrency(amount, summary.currency ?? currency);
    const rhythm = payoutRhythm(summary);
    const hasUpcoming = summary.upcoming_payouts.length > 0 || summary.schedule.length > 0;

    return (
        <section className={classes.section}>
            {title}

            <div className={`${classes.stats} ${classes.payoutStats}`}>
                <div className={classes.stat}>
                    <span className={classes.statLabel}>{t({message: 'Pending', context: 'stripe balance'})}</span>
                    <span className={classes.statValue}>{money(summary.pending)}</span>
                </div>
                <div className={classes.stat}>
                    <span className={classes.statLabel}>{t({message: 'Available', context: 'stripe balance'})}</span>
                    <span className={classes.statValue}>{money(summary.available)}</span>
                </div>
                <div className={classes.stat}>
                    <span className={classes.statLabel}><Trans>Already paid out</Trans></span>
                    <span className={classes.statValue}>{money(summary.paid_out)}</span>
                </div>
            </div>

            {summary.payments_count > 0 && (
                <p className={classes.payoutNote}>
                    <Trans>
                        Net amounts: {money(summary.gross_sales)} paid online, minus {money(summary.platform_fees)} for
                        PICHA and {money(summary.stripe_fees)} of Stripe fees.
                    </Trans>
                </p>
            )}
            {rhythm && <p className={classes.payoutNote}>{rhythm}</p>}

            <h3 className={classes.payoutSubtitle}><Trans>Upcoming payouts</Trans></h3>

            {!hasUpcoming && <p className={classes.muted}><Trans>No payout planned for now.</Trans></p>}

            {hasUpcoming && (
                <div className={classes.orders}>
                    {summary.upcoming_payouts.map((payout, index) => (
                        <div key={`payout-${index}`} className={classes.orderRow}>
                            <div className={classes.orderWho}>
                                <span className={classes.orderName}>
                                    {payout.arrival_date ? dayLabel(payout.arrival_date) : t`Soon`}
                                </span>
                                <span className={classes.orderMeta}><Trans>On its way to your bank</Trans></span>
                            </div>
                            <span className={classes.orderAmount}>{money(payout.amount)}</span>
                        </div>
                    ))}
                    {summary.schedule.map((day) => (
                        <div key={day.date} className={classes.orderRow}>
                            <div className={classes.orderWho}>
                                <span className={classes.orderName}>{dayLabel(day.date)}</span>
                            </div>
                            <span className={classes.orderAmount}>{money(day.amount)}</span>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
};
