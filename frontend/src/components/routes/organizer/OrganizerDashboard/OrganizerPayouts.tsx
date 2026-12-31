import {Skeleton} from '@mantine/core';
import {t, Trans} from '@lingui/macro';

import {useGetOrganizerPayoutsSummary} from "../../../../queries/useGetOrganizerPayoutsSummary.ts";
import {formatCurrency} from "../../../../utilites/currency.ts";
import {formatDateWithLocale} from "../../../../utilites/dates.ts";
import classes from './OrganizerDashboard.module.scss';

const MAX_PLANNED_ROWS = 3;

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
    const plannedPayouts = summary.planned_payouts ?? [];
    const nextPayouts = plannedPayouts.slice(0, MAX_PLANNED_ROWS);
    const laterAmount = plannedPayouts.slice(MAX_PLANNED_ROWS).reduce((total, payout) => total + payout.amount, 0);
    const onTheWay = summary.upcoming_payouts.reduce((total, payout) => total + payout.amount, 0);
    const toReceive = summary.pending + summary.available + onTheWay;

    const rows = [
        ...summary.upcoming_payouts.map((payout) => ({
            label: payout.arrival_date ? dayLabel(payout.arrival_date) : t`Soon`,
            meta: t`On its way to your bank`,
            amount: payout.amount,
        })),
        ...nextPayouts.map((payout) => ({
            label: t`Around ${dayLabel(payout.date)}`,
            meta: null,
            amount: payout.amount,
        })),
        ...(laterAmount > 0 ? [{label: t({message: 'Later', context: 'bank transfers'}), meta: null, amount: laterAmount}] : []),
    ];

    return (
        <section className={classes.section}>
            {title}

            <div className={classes.payoutTotal}>
                <span className={classes.statValue}>{money(toReceive)}</span>
                {summary.paid_out > 0 && (
                    <span className={classes.payoutNote}><Trans>Already received: {money(summary.paid_out)}</Trans></span>
                )}
                {summary.payout_interval === 'manual' && toReceive > 0 && (
                    <span className={classes.payoutNote}>
                        <Trans>Stripe pays out when you ask for it from your Stripe account.</Trans>
                    </span>
                )}
            </div>

            {rows.length > 0 && (
                <>
                    <h3 className={classes.payoutSubtitle}><Trans>Upcoming payouts</Trans></h3>
                    <div className={classes.orders}>
                        {rows.map((row, index) => (
                            <div key={`${row.label}-${index}`} className={classes.orderRow}>
                                <div className={classes.orderWho}>
                                    <span className={classes.orderName}>{row.label}</span>
                                    {row.meta && <span className={classes.orderMeta}>{row.meta}</span>}
                                </div>
                                <span className={classes.orderAmount}>{money(row.amount)}</span>
                            </div>
                        ))}
                    </div>
                </>
            )}
        </section>
    );
};
