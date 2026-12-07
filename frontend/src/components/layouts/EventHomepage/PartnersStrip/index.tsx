import {t} from "@lingui/macro";
import {Image} from "../../../../types.ts";
import classes from "./PartnersStrip.module.scss";

interface PartnersStripProps {
    images?: Image[];
}

export const footerPartnerLogos = (images?: Image[]): Image[] => (images ?? [])
    .filter(image => image.type === 'EVENT_FOOTER_PARTNER_LOGO' && !!image.url)
    .sort((a, b) => Number(a.id) - Number(b.id));

export const PartnersStrip = ({images}: PartnersStripProps) => {
    const logos = footerPartnerLogos(images);
    if (logos.length === 0) {
        return null;
    }

    return (
        <section className={classes.partners} aria-label={t`Partners`}>
            <h2 className={classes.title}>{t`Partners`}</h2>
            <ul className={classes.logos}>
                {logos.map(logo => (
                    <li key={logo.id} className={classes.item}>
                        <img src={logo.url} alt={t`Partner logo`} loading="lazy" className={classes.logo}/>
                    </li>
                ))}
            </ul>
        </section>
    );
};
