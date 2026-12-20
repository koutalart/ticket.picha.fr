import {t} from "@lingui/macro";
import {Button} from "@mantine/core";
import {IconBrandWhatsapp, IconUsers} from "@tabler/icons-react";
import {Event} from "../../../types.ts";
import {eventHomepageUrl} from "../../../utilites/urlHelper.ts";
import classes from '../AddToCalendarCTA/AddToCalendarCTA.module.scss';

export const InviteFriendsCTA = ({event}: { event: Event }) => {
    const message = t`I'm going to ${event.title}, come with me! Tickets here: ${eventHomepageUrl(event)}`;

    return (
        <div className={classes.container}>
            <div className={classes.iconContainer}>
                <IconUsers size={24}/>
            </div>
            <div className={classes.content}>
                <span className={classes.title}>{t`Better with friends`}</span>
                <span className={classes.subtitle}>{t`Invite them on WhatsApp in one tap`}</span>
            </div>
            <Button
                component="a"
                href={`https://wa.me/?text=${encodeURIComponent(message)}`}
                target="_blank"
                rel="noopener noreferrer"
                variant="filled"
                size="sm"
                leftSection={<IconBrandWhatsapp size={16}/>}
            >
                {t`Invite on WhatsApp`}
            </Button>
        </div>
    );
};
