import {useQuery} from "@tanstack/react-query";
import {orderClientPublic} from "../api/order.client.ts";
import {ExistingOrderCheck, IdParam} from "../types.ts";

export const GET_EXISTING_ORDER_PUBLIC_QUERY_KEY = 'getExistingOrderPublic';

export const useGetExistingOrderPublic = (eventId: IdParam, orderShortId: IdParam, enabled = true) => {
    return useQuery<ExistingOrderCheck>({
        queryKey: [GET_EXISTING_ORDER_PUBLIC_QUERY_KEY, eventId, orderShortId],
        queryFn: async () => {
            const {data} = await orderClientPublic.getExistingOrder(eventId, orderShortId);
            return data;
        },
        enabled: enabled && !!eventId && !!orderShortId,
        refetchOnWindowFocus: false,
        retry: false,
    });
};
