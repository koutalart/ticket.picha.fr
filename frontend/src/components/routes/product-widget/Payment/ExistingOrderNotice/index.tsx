import {t} from "@lingui/macro";
import {IconInfoCircle} from "@tabler/icons-react";
import classes from "./ExistingOrderNotice.module.scss";

export const ExistingOrderNotice = () => (
    <div className={classes.notice} role="status">
        <IconInfoCircle size={20} className={classes.icon} aria-hidden/>
        <div>
            <p className={classes.title}>{t`You may already have tickets for this event`}</p>
            <p className={classes.text}>
                {t`An order or reservation already exists with this email or phone number. If you want extra tickets, carry on. Otherwise, check your emails and text messages before paying.`}
            </p>
        </div>
    </div>
);
