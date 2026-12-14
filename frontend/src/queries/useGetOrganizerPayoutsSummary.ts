import {useQuery} from "@tanstack/react-query";
import {IdParam} from "../types.ts";
import {organizerClient} from "../api/organizer.client.ts";

export const GET_ORGANIZER_PAYOUTS_SUMMARY_QUERY_KEY = 'getOrganizerPayoutsSummary';

export const useGetOrganizerPayoutsSummary = (organizerId: IdParam, currencyCode?: string) => {
    return useQuery({
        queryKey: [GET_ORGANIZER_PAYOUTS_SUMMARY_QUERY_KEY, organizerId, currencyCode],
        enabled: !!organizerId && !!currencyCode,
        staleTime: 5 * 60 * 1000,
        queryFn: async () => {
            const {data} = await organizerClient.getPayoutsSummary(organizerId, currencyCode as string);
            return data;
        }
    });
};
