import {LoaderFunctionArgs} from "react-router";
import {isLegalSlug} from "../components/routes/legal/legalSlugs.ts";

export const legalPageLoader = ({params}: LoaderFunctionArgs) => {
    if (!isLegalSlug(params.slug)) {
        throw new Response('Not Found', {status: 404});
    }

    return {slug: params.slug};
};
