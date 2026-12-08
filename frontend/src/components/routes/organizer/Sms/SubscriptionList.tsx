import {useState} from "react";
import {useDebouncedValue} from "@mantine/hooks";
import {t} from "@lingui/macro";
import {Badge, Button, Group, Pagination, Table, Text, TextInput} from "@mantine/core";
import {IconDownload, IconSearch} from "@tabler/icons-react";
import {IdParam, SmsSubscription} from "../../../../types.ts";
import {useGetSmsSubscriptions} from "../../../../queries/useGetSmsSubscriptions.ts";
import {smsClient} from "../../../../api/sms.client.ts";
import {downloadBinary} from "../../../../utilites/download.ts";
import {showError, showSuccess} from "../../../../utilites/notifications.tsx";
import {formatDateWithLocale} from "../../../../utilites/dates.ts";
import {formatNumber} from "../../../../utilites/helpers.ts";
import {Card} from "../../../common/Card";

interface SubscriptionListProps {
    organizerId: IdParam;
    timezone: string;
}

const statusBadge = (subscription: SmsSubscription) => {
    if (subscription.is_active) {
        return <Badge color="green" variant="light">{t`Subscribed`}</Badge>;
    }

    return <Badge color="gray" variant="light">{subscription.opted_out ? t`Replied STOP` : t`Unsubscribed`}</Badge>;
};

export const SubscriptionList = ({organizerId, timezone}: SubscriptionListProps) => {
    const [search, setSearch] = useState('');
    const [debouncedSearch] = useDebouncedValue(search, 300);
    const [page, setPage] = useState(1);
    const [exporting, setExporting] = useState(false);
    const subscriptionsQuery = useGetSmsSubscriptions(organizerId, {query: debouncedSearch || undefined, page});
    const subscriptions = subscriptionsQuery.data?.data ?? [];
    const meta = subscriptionsQuery.data?.meta;
    const activeCount = meta?.active_count ?? 0;

    const exportSubscriptions = async () => {
        setExporting(true);
        try {
            const blob = await smsClient.exportSubscriptions(organizerId);
            downloadBinary(blob, `inscrits-sms-${organizerId}.csv`);
            showSuccess(t`Subscribers exported`);
        } catch {
            showError(t`Unable to export the subscribers`);
        } finally {
            setExporting(false);
        }
    };

    return (
        <>
            <Text size="sm" c="dimmed" mb="md">
                {t`People who signed up to your SMS list from your website. A person who replies STOP is unsubscribed automatically. The export only contains the active subscribers.`}
            </Text>

            <Card>
                <Group gap="sm" mb="md" align="flex-start">
                    <TextInput
                        value={search}
                        onChange={(event) => {
                            setSearch(event.currentTarget.value);
                            setPage(1);
                        }}
                        placeholder={t`Search by first name, phone or source`}
                        aria-label={t`Search by first name, phone or source`}
                        leftSection={<IconSearch size={16}/>}
                        style={{flex: 1, minWidth: 200}}
                    />
                    <Button
                        variant="light"
                        leftSection={<IconDownload size={16}/>}
                        loading={exporting}
                        disabled={activeCount === 0}
                        onClick={exportSubscriptions}
                    >
                        {t`Export (CSV)`}
                    </Button>
                </Group>

                {meta && (
                    <Text size="sm" fw={600} mb="sm">
                        {t`${formatNumber(activeCount)} active subscriber(s)`}
                    </Text>
                )}

                {subscriptionsQuery.isFetched && subscriptions.length === 0 ? (
                    <Text size="sm" c="dimmed">
                        {debouncedSearch ? t`No subscriber matches your search.` : t`No subscriber yet.`}
                    </Text>
                ) : (
                    <Table.ScrollContainer minWidth={640}>
                        <Table verticalSpacing="sm">
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t`First name`}</Table.Th>
                                    <Table.Th>{t`Phone`}</Table.Th>
                                    <Table.Th>{t`Source`}</Table.Th>
                                    <Table.Th>{t`Consent date`}</Table.Th>
                                    <Table.Th>{t`Status`}</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {subscriptions.map(subscription => (
                                    <Table.Tr key={subscription.id}>
                                        <Table.Td><Text size="sm">{subscription.first_name}</Text></Table.Td>
                                        <Table.Td><Text size="sm" style={{whiteSpace: 'nowrap'}}>{subscription.phone}</Text></Table.Td>
                                        <Table.Td><Text size="sm" c="dimmed">{subscription.source || '-'}</Text></Table.Td>
                                        <Table.Td>
                                            <Text size="sm" style={{whiteSpace: 'nowrap'}}>
                                                {formatDateWithLocale(subscription.consented_at, 'shortDateTime', timezone)}
                                            </Text>
                                        </Table.Td>
                                        <Table.Td>{statusBadge(subscription)}</Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </Table.ScrollContainer>
                )}

                {meta && meta.last_page > 1 && (
                    <Group justify="center" mt="md">
                        <Pagination size="sm" value={page} onChange={setPage} total={meta.last_page}/>
                    </Group>
                )}
            </Card>
        </>
    );
};
