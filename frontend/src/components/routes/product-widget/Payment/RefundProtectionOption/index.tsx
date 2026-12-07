import {t} from "@lingui/macro";
import {Checkbox} from "@mantine/core";
import {IconShieldCheck} from "@tabler/icons-react";
import classNames from "classnames";
import {RefundProtectionOffer} from "../../../../../types.ts";
import {formatCurrency} from "../../../../../utilites/currency.ts";
import classes from "./RefundProtectionOption.module.scss";

interface RefundProtectionOptionProps {
    offer: RefundProtectionOffer;
    checked: boolean;
    disabled?: boolean;
    onChange: (enabled: boolean) => void;
}

const perTicket = (unitPrice: string) => t`${unitPrice} per ticket`;

export const RefundProtectionOption = ({offer, checked, disabled = false, onChange}: RefundProtectionOptionProps) => {
    const isDisabled = disabled || offer.is_locked;
    const price = formatCurrency(offer.total_before_additions, offer.currency);
    const extraFees = Math.round((Number(offer.total_fee) + Number(offer.total_tax)) * 100) / 100;
    const formattedFees = formatCurrency(extraFees, offer.currency);
    const mandatoryQuantity = Number(offer.mandatory_quantity) || 0;
    const isMixed = mandatoryQuantity > 0 && !offer.is_locked;
    const unitPrice = offer.quantity > 0
        ? formatCurrency(Number(offer.total_before_additions) / offer.quantity, offer.currency)
        : price;

    if (offer.is_locked) {
        const label = t`Peace of mind option included: ${price}`;
        const included = offer.is_per_ticket && offer.quantity > 1
            ? t`${unitPrice} per ticket, included in your price`
            : t`Included in your price`;

        return (
            <label className={classNames(classes.option, classes.checked, classes.disabled)}>
                <IconShieldCheck size={22} className={classes.icon}/>
                <div className={classes.body}>
                    <div className={classes.label}>{label}</div>
                    <div className={classes.details}>
                        {extraFees > 0 ? `${included} ${t`+ ${formattedFees} in fees`}` : included}
                    </div>
                    <div className={classes.details}>{t`Your ticket refunded under the event's conditions`}</div>
                </div>
                <Checkbox
                    className={classes.checkbox}
                    checked={checked}
                    disabled
                    onChange={() => undefined}
                    aria-label={label}
                />
            </label>
        );
    }

    const totalWithFees = Number(offer.total_gross) || Number(offer.total_before_additions) + extraFees;
    const unitPriceWithFees = formatCurrency(totalWithFees / Math.max(1, offer.quantity), offer.currency);
    const amount = offer.is_per_ticket && offer.quantity > 1
        ? perTicket(unitPriceWithFees)
        : formatCurrency(totalWithFees, offer.currency);
    const headline = isMixed
        ? t`Your other tickets refunded if you can't make it`
        : t`Ticket refunded if you can't make it`;
    const priceLine = t`Peace of mind option, ${amount}`;

    return (
        <label className={classNames(classes.option, classes.highlight, {
            [classes.checked]: checked,
            [classes.disabled]: isDisabled,
            [classes.invite]: !checked && !isDisabled,
        })}>
            <div className={classes.highlightHeader}>
                <span className={classes.badge}>{t`Recommended`}</span>
            </div>
            <div className={classes.highlightRow}>
                <div className={classes.body}>
                    <div className={classes.headline}>{headline}</div>
                    <div className={classes.details}>{priceLine}</div>
                </div>
                <Checkbox
                    className={classes.checkbox}
                    size="md"
                    checked={checked}
                    disabled={isDisabled}
                    onChange={(event) => onChange(event.currentTarget.checked)}
                    aria-label={`${headline}. ${priceLine}`}
                />
            </div>
        </label>
    );
};
