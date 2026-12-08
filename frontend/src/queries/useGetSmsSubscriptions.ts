import {keepPreviousData, useQuery} from "@tanstack/react-query";
import {IdParam} from "../types.ts";
import {smsClient, SmsSubscriptionsParams} from "../api/sms.client.ts";

export const GET_SMS_SUBSCRIPTIONS_QUERY_KEY = 'getSmsSubscriptions';

export const useGetSmsSubscriptions = (organizerId: IdParam, params: SmsSubscriptionsParams) => {
    return useQuery({
        queryKey: [GET_SMS_SUBSCRIPTIONS_QUERY_KEY, organizerId, params],
        queryFn: () => smsClient.subscriptions(organizerId, params),
        enabled: !!organizerId,
        placeholderData: keepPreviousData,
    });
};
