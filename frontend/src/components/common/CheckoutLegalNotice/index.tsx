import {Trans} from "@lingui/macro";
import classNames from "classnames";
import {getPrivacyPolicyUrl, getTermsOfSaleUrl} from "../../../utilites/branding.ts";
import classes from "./CheckoutLegalNotice.module.scss";

interface CheckoutLegalNoticeProps {
    action: 'pay' | 'confirm';
    className?: string;
}

/**
 * Replaces the terms checkbox: placing the order means accepting the terms of sale and the privacy policy.
 */
export const CheckoutLegalNotice = ({action, className}: CheckoutLegalNoticeProps) => {
    const termsUrl = getTermsOfSaleUrl();
    const privacyUrl = getPrivacyPolicyUrl();

    return (
        <p className={classNames(classes.notice, className)}>
            {action === 'pay' ? (
                <Trans>
                    By paying, you accept the <a href={termsUrl} target="_blank" rel="noopener noreferrer">terms of sale</a> and the <a href={privacyUrl} target="_blank" rel="noopener noreferrer">privacy policy</a>
                </Trans>
            ) : (
                <Trans>
                    By confirming, you accept the <a href={termsUrl} target="_blank" rel="noopener noreferrer">terms of sale</a> and the <a href={privacyUrl} target="_blank" rel="noopener noreferrer">privacy policy</a>
                </Trans>
            )}
        </p>
    );
};
