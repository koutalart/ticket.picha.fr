import React from 'react';
import {formatCurrency} from "../../../utilites/currency.ts";
import {Product, ProductPrice, TaxAndFeeType} from "../../../types.ts";
import {t} from "@lingui/macro";
import {Popover} from "@mantine/core";
import {IconInfoCircle} from "@tabler/icons-react";
import {getFeesIncludedPrice, getIncludedRefundProtection, getMandatoryFees} from "../../../utilites/refundProtection.ts";

interface CurrencyProps {
    price?: number | null | undefined;
    currency?: string;
    strikeThrough?: boolean;
    className?: string;
    freeLabel?: string | null;
}

export const Currency: React.FC<CurrencyProps> = ({
                                                      price,
                                                      currency = 'USD',
                                                      strikeThrough,
                                                      className,
                                                      freeLabel,
                                                  }) => {
    if (!price) {
        return freeLabel ? freeLabel : formatCurrency(0, currency);
    }

    let formattedPrice = <>{formatCurrency(price, currency)}</>;

    if (strikeThrough) {
        formattedPrice = <s>{formattedPrice}</s>;
    }

    return (
        <span className={className}>
            {formattedPrice}
        </span>
    );
};

interface ProductPriceProps {
    product: Product;
    price: ProductPrice;
    currency?: string;
    className?: string;
    freeLabel?: string | null;
    taxAndServiceFeeDisplayType?: 'INCLUSIVE' | 'EXCLUSIVE';
}

export const ProductPriceDisplay: React.FC<ProductPriceProps> = ({
                                                                   product,
                                                                   price,
                                                                   currency = 'USD',
                                                                   className,
                                                                   freeLabel,
                                                                   taxAndServiceFeeDisplayType = 'exclusive',
                                                               }) => {
    const includedProtection = getIncludedRefundProtection(price);
    const fees = getMandatoryFees(price);
    const taxes = Number(price.tax_total) || 0;
    const isInclusive = taxAndServiceFeeDisplayType === 'INCLUSIVE';
    // Mandatory fees are always part of the price shown; taxes follow the event display mode.
    const displayPrice = getFeesIncludedPrice(Number(price.price) + (isInclusive ? taxes : 0), price);
    const totalTaxAndFees = taxes + fees;

    // Order taxes and service fees for display
    const orderedFees = [...(product.taxes || [])].sort((a, b) => a.type.localeCompare(b.type));
    const feeDescriptions = orderedFees.map(fee => fee.name).join(', ');
    const taxDescriptions = orderedFees.filter(fee => fee.type === TaxAndFeeType.Tax).map(fee => fee.name).join(', ');

    const getTextAppendage = () => {
        if (isInclusive || taxes === 0) {
            return `incl. ${feeDescriptions}`;
        }
        return `excl. ${formatCurrency(taxes, currency)} ${taxDescriptions}`;
    };

    const appendedText = totalTaxAndFees === 0 ? '' : (
        <>
            <Popover>
                <Popover.Target>
                    <span style={{cursor: 'pointer'}}> <IconInfoCircle size={18}/> </span>
                </Popover.Target>
                <Popover.Dropdown>
                    {getTextAppendage()}
                </Popover.Dropdown>
            </Popover>
        </>
    )

    const formattedPrice = formatCurrency(displayPrice, currency);

    if (displayPrice === 0 && totalTaxAndFees === 0) {
        return <span className={className}>{freeLabel || t`Free`}</span>;
    }

    return (
        <div className={className}>
            <div>{formattedPrice}</div>
            {includedProtection > 0 && (
                <div className={'hi-price-protection-included'} style={{fontSize: '.8em', opacity: .8}}>
                    {t`Peace of mind option included`}
                </div>
            )}
            <div>{appendedText}</div>
        </div>
    );
};
