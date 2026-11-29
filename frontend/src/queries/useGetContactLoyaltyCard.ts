import {useQuery} from "@tanstack/react-query";
import {IdParam} from "../types.ts";
import {loyaltyClient} from "../api/loyalty.client.ts";

export const GET_CONTACT_LOYALTY_CARD_QUERY_KEY = 'getContactLoyaltyCard';

export const useGetContactLoyaltyCard = (organizerId: IdParam, contactId: IdParam) => {
    return useQuery({
        queryKey: [GET_CONTACT_LOYALTY_CARD_QUERY_KEY, organizerId, contactId],
        queryFn: async () => {
            const {data} = await loyaltyClient.getContactCard(organizerId, contactId);
            return data;
        },
        enabled: !!organizerId && !!contactId,
    });
};
