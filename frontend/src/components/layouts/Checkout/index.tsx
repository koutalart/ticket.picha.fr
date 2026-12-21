import {orderTicketCount} from "../../../utilites/trackingPixels/orderTicketCount.ts";
import {Outlet, useBlocker, useLocation, useNavigate, useParams} from "react-router";
import classes from './Checkout.module.scss';
import {useGetOrderPublic} from "../../../queries/useGetOrderPublic.ts";
import {t} from "@lingui/macro";
import {Countdown} from "../../common/Countdown";
import {ActionIcon, Button, Group, Modal, Tooltip} from "@mantine/core";
import {IconArrowLeft, IconPrinter, IconReceipt} from "@tabler/icons-react";
import {eventHomepagePath, eventHomepageUrl} from "../../../utilites/urlHelper.ts";
import {ShareComponent} from "../../common/ShareIcon";
import {AddToEventCalendarButton} from "../../common/AddEventToCalendarButton";
import {ProgressStepper} from "../../common/ProgressStepper";
import {useMediaQuery} from "@mantine/hooks";
import React, {useEffect, useState} from "react";
import {Invoice} from "../../../types.ts";
import {orderClientPublic} from "../../../api/order.client.ts";
import {downloadBinary} from "../../../utilites/download.ts";
import {withLoadingNotification} from "../../../utilites/withLoadingNotification.tsx";
import {useAbandonOrderPublic} from "../../../mutations/useAbandonOrderPublic.ts";
import {showError, showInfo} from "../../../utilites/notifications.tsx";
import {isDateInFuture, parseUtcTimestamp} from "../../../utilites/dates.ts";
import {useGetServerClockOffset} from "../../../queries/useGetServerClockOffset.ts";
import {detectMode, getDarkSurfaceColor} from "../../../utilites/themeUtils.ts";
import {CheckoutThemeProvider} from "./CheckoutThemeProvider.tsx";
import {useOrganizerTrackingPixels} from "../../../hooks/useOrganizerTrackingPixels";
import {trackPixelEvent, hasActivePixels} from "../../../utilites/trackingPixels";
import {useGetEventPublic} from "../../../queries/useGetEventPublic.ts";
import {getFullscreenHero} from "../../../utilites/fullscreenHero.ts";
import {buildHomepageFontStack, isOrganizerFontActive} from "../../../constants/homepageFonts.ts";
import {ensureHomepageFontLoaded, ORGANIZER_FONT_ATTRIBUTE} from "../../../utilites/fontLoader.ts";
import {
    EventImmersiveBackdrop,
    EventImmersiveBrandBar,
    EventImmersiveContext,
    EventImmersiveSignature
} from "../../common/EventImmersiveShell";
import {EventImmersiveFooter} from "../../common/EventImmersiveFooter";

const DEFAULT_ACCENT = '#8b5cf6';

const Checkout = () => {
    const {eventId, orderShortId} = useParams();
    const {data: order} = useGetOrderPublic(eventId, orderShortId, ['event']);
    const event = order?.event;
    const {data: publicEvent} = useGetEventPublic(eventId, !!eventId);
    const fullscreenHero = getFullscreenHero(publicEvent);
    const navigate = useNavigate();
    const location = useLocation();
    const orderIsCompleted = order?.status === 'COMPLETED';
    const orderIsReserved = order?.status === 'RESERVED';
    const orderIsAwaitingOfflinePayment = order?.status === 'AWAITING_OFFLINE_PAYMENT';
    const isMobile = useMediaQuery('(max-width: 768px)');
    const [isExpired, setIsExpired] = useState(false);
    const orderHasAttendees = order?.attendees && order.attendees.length > 0;
    const [showAbandonDialog, setShowAbandonDialog] = useState(false);
    const [pendingNavigation, setPendingNavigation] = useState<string | null>(null);
    const [isAbandoning, setIsAbandoning] = useState(false);
    const abandonOrderMutation = useAbandonOrderPublic();

    const getCurrentStep = (): 'details' | 'payment' | 'summary' => {
        const pathname = location.pathname;
        if (pathname.includes('/payment')) return 'payment';
        if (pathname.includes('/summary')) return 'summary';
        return 'details';
    };
    const currentStep = getCurrentStep();

    const {offset: clockOffset, isSettled: isClockSettled} = useGetServerClockOffset(orderIsReserved);
    const hasValidReservationDeadline = parseUtcTimestamp(order?.reserved_until) !== null;

    const isOrderReservedAndNotExpired = orderIsReserved && order?.reserved_until
        && isDateInFuture(order.reserved_until, clockOffset);

    const blocker = useBlocker(
        ({currentLocation, nextLocation}) => {
            const isLeavingCheckout = !nextLocation.pathname.startsWith('/checkout/');
            return (
                !isAbandoning &&
                !!isOrderReservedAndNotExpired &&
                currentLocation.pathname !== nextLocation.pathname &&
                isLeavingCheckout
            );
        }
    );

    const handleExpiry = () => {
        setIsExpired(true);
    };

    const handleReturn = () => {
        navigate(`/event/${event?.id}/${event?.slug}`);
    };

    const handleInvoiceDownload = async (invoice: Invoice) => {
        await withLoadingNotification(
            async () => {
                const blob = await orderClientPublic.downloadInvoice(eventId, orderShortId);
                downloadBinary(blob, invoice.invoice_number + '.pdf');
            },
            {
                loading: {
                    title: t`Downloading Invoice`,
                    message: t`Please wait while we prepare your invoice...`
                },
                success: {
                    title: t`Success`,
                    message: t`Invoice downloaded successfully`
                },
                error: {
                    title: t`Error`,
                    message: t`Failed to download invoice. Please try again.`
                }
            }
        );
    }

    const handleAbandonConfirm = async () => {
        setIsAbandoning(true);
        try {
            await abandonOrderMutation.mutateAsync({
                eventId: Number(eventId),
                orderShortId: String(orderShortId),
            });
        } catch (error) {
            showError(t`Failed to abandon order. Please try again.`);
        } finally {
            setShowAbandonDialog(false);
            showInfo(t`Your order has been cancelled.`);

            if (blocker.state === 'blocked') {
                blocker.proceed();
            } else if (pendingNavigation) {
                navigate(pendingNavigation);
            }

            setPendingNavigation(null);
            setIsAbandoning(false);
        }
    };

    const handleAbandonCancel = () => {
        if (blocker.state === 'blocked') {
            blocker.reset();
        }
        setShowAbandonDialog(false);
        setPendingNavigation(null);
    };

    const handleEventHomepageClick = (e: React.MouseEvent) => {
        if (isOrderReservedAndNotExpired && event) {
            e.preventDefault();
            setPendingNavigation(eventHomepagePath(event));
            setShowAbandonDialog(true);
        } else if (event) {
            navigate(eventHomepagePath(event));
        }
    };

    useEffect(() => {
        if (blocker.state === 'blocked') {
            setShowAbandonDialog(true);
        }
    }, [blocker.state]);

    const publicFontFamily = publicEvent?.settings?.homepage_theme_settings?.font_family;
    const publicOrganizerFont = publicEvent?.organizer?.custom_font;
    const organizerFontActive = isOrganizerFontActive(publicFontFamily, publicOrganizerFont);
    const organizerFontStack = organizerFontActive || fullscreenHero.enabled
        ? buildHomepageFontStack(publicFontFamily, publicOrganizerFont)
        : undefined;

    useEffect(() => {
        if (organizerFontStack) {
            ensureHomepageFontLoaded(publicFontFamily, publicOrganizerFont);
        }
    }, [organizerFontStack, publicFontFamily, publicOrganizerFont]);

    const {consentGranted} = useOrganizerTrackingPixels(
        publicEvent?.organizer?.settings?.tracking_pixels
    );

    useEffect(() => {
        if (event && orderIsReserved && consentGranted && hasActivePixels()) {
            trackPixelEvent({
                eventName: 'InitiateCheckout',
                value: Number(order?.total_gross) || 0,
                currency: order?.currency || event.currency,
                contentName: event.title,
                contentId: event.id,
                numItems: orderTicketCount(order, publicEvent),
                eventId: order?.short_id ? `checkout_${order.short_id}` : undefined,
            });
        }
    }, [event?.id, orderIsReserved, consentGranted]);

    useEffect(() => {
        if (!event || !order || !consentGranted || !hasActivePixels()) return;
        if (!orderIsCompleted && !orderIsAwaitingOfflinePayment) return;

        const key = `purchase_tracked_${order.short_id}`;
        if (typeof sessionStorage !== 'undefined' && sessionStorage.getItem(key)) return;

        trackPixelEvent({
            eventName: 'Purchase',
            value: Number(order.total_gross) || 0,
            currency: order.currency || event.currency,
            contentName: event.title,
            contentId: event.id,
            transactionId: order.short_id,
            eventId: `order_${order.short_id}`,
        });

        if (typeof sessionStorage !== 'undefined') {
            sessionStorage.setItem(key, '1');
        }
    }, [order?.status, order?.short_id, consentGranted]);

    // Get accent color from event settings, derive mode from homepage background
    const homepageSettings = event?.settings?.homepage_theme_settings;
    const accentColor = homepageSettings?.accent || DEFAULT_ACCENT;
    // Mode is derived from the homepage background color (light homepage = light checkout)
    const checkoutMode = fullscreenHero.enabled
        ? 'dark'
        : homepageSettings?.mode || detectMode(homepageSettings?.background || '#ffffff');

    return (
        <CheckoutThemeProvider accentColor={accentColor} mode={checkoutMode} fontFamily={organizerFontStack}
                               backgroundColor={fullscreenHero.enabled ? fullscreenHero.settings.background : undefined}>
            <div className={classes.container} data-mode={checkoutMode} data-immersive={fullscreenHero.enabled || undefined}
                 style={{
                     ...(organizerFontStack ? {fontFamily: organizerFontStack} : {}),
                     ...(fullscreenHero.enabled ? {'--event-dark-surface': getDarkSurfaceColor(fullscreenHero.settings.background)} : {}),
                 } as React.CSSProperties}
                 {...(organizerFontActive ? {[ORGANIZER_FONT_ATTRIBUTE]: ''} : {})}>
                {fullscreenHero.enabled && (
                    <EventImmersiveBackdrop
                        coverVideo={fullscreenHero.coverVideo}
                        coverVideoMobile={fullscreenHero.coverVideoMobile}
                        coverImage={fullscreenHero.coverImage}
                    />
                )}
                <div className={classes.mainContent}>
                    {fullscreenHero.enabled && (
                        <EventImmersiveBrandBar
                            partnerLogo={fullscreenHero.partnerLogo}
                            brandLogo={fullscreenHero.brandLogo}
                            organizerLogo={fullscreenHero.organizerLogo}
                            organizerName={publicEvent?.organizer?.name}
                        />
                    )}
                    <header className={classes.header}>
                        {(event) && (
                            <div className={classes.actionBar}>
                                <Group justify="space-between" wrap="nowrap">
                                    <Button
                                        title={t`Back to event page`}
                                        variant="subtle"
                                        leftSection={<IconArrowLeft size={20}/>}
                                        onClick={handleEventHomepageClick}
                                    >
                                        {!isMobile && t`Event Homepage`}
                                    </Button>

                                    {orderIsReserved && (
                                        <ProgressStepper
                                            isPaymentRequired={!!order.is_payment_required}
                                            currentStep={currentStep}
                                        />
                                    )}

                                    {(orderIsCompleted || orderIsAwaitingOfflinePayment) && (
                                        <span className={classes.title}>
                                            {t`Your Order`}
                                        </span>
                                    )}

                                    {orderIsReserved && hasValidReservationDeadline && isClockSettled && (
                                        <Group gap="5px" className={classes.timerGroup}>
                                            <span className={classes.timerLabel}>
                                                {t`Time left:`}
                                            </span>
                                            <Countdown
                                                displayType={'short'}
                                                className={classes.countdown}
                                                closeToExpiryClassName={classes.countdownCloseToExpiry}
                                                targetDate={order.reserved_until}
                                                clockOffset={clockOffset}
                                                onExpiry={handleExpiry}
                                            />
                                        </Group>
                                    )}

                                    {(orderIsCompleted || orderIsAwaitingOfflinePayment) && (
                                        <Group gap="2px">
                                            <ShareComponent
                                                title={event.title}
                                                text={t`Check out this event!`}
                                                url={eventHomepageUrl(event, publicEvent?.organizer)}
                                                hideShareButtonText={isMobile}
                                            />

                                            <AddToEventCalendarButton event={event}/>

                                            {orderHasAttendees && (
                                                <Tooltip label={t`Print Tickets`}>
                                                    <ActionIcon
                                                        variant="subtle"
                                                        onClick={() => window?.open(`/order/${eventId}/${orderShortId}/print`, '_blank')}
                                                    >
                                                        <IconPrinter size={20}/>
                                                    </ActionIcon>
                                                </Tooltip>
                                            )}

                                            {order.latest_invoice && (
                                                <Tooltip
                                                    label={t`Download Invoice`}>
                                                    <ActionIcon
                                                        variant="subtle"
                                                        onClick={() => handleInvoiceDownload(order.latest_invoice as Invoice)}
                                                    >
                                                        <IconReceipt size={20}/>
                                                    </ActionIcon>
                                                </Tooltip>
                                            )}
                                        </Group>
                                    )}
                                </Group>
                            </div>
                        )}
                    </header>
                    <EventImmersiveContext.Provider value={fullscreenHero.enabled}>
                        <Outlet/>
                    </EventImmersiveContext.Provider>
                    {fullscreenHero.enabled && publicEvent && (
                        <>
                            <EventImmersiveSignature
                                tagline={fullscreenHero.settings.hero_tagline}
                                signatureLogo={fullscreenHero.signatureLogo}
                            />
                            <EventImmersiveFooter event={publicEvent}/>
                        </>
                    )}
                </div>
            </div>

            <Modal
                opened={isExpired}
                onClose={handleReturn}
                withCloseButton={false}
                centered
                size="m"
            >
                <div style={{textAlign: 'center', padding: '20px 0'}}>
                    <h3 style={{color: 'var(--checkout-text-primary)', margin: '0 0 8px 0'}}>
                        {t`You have run out of time to complete your order.`}
                    </h3>
                    <p style={{color: 'var(--checkout-text-secondary)', margin: '0'}}>
                        {t`Please return to the event page to start over.`}
                    </p>
                    <Button
                        onClick={handleReturn}
                        variant="filled"
                        mt="xl"
                    >
                        {t`Return to Event Page`}
                    </Button>
                </div>
            </Modal>

            <Modal
                opened={showAbandonDialog}
                onClose={handleAbandonCancel}
                withCloseButton={false}
                centered
                size="m"
            >
                <div style={{textAlign: 'center', padding: '20px 0'}}>
                    <h3 style={{color: 'var(--checkout-text-primary)', margin: '0 0 8px 0'}}>
                        {t`Are you sure you want to leave?`}
                    </h3>
                    <p style={{color: 'var(--checkout-text-secondary)', margin: '0'}}>
                        {t`Your current order will be lost.`}
                    </p>
                    <Group justify="center" gap="md" mt="xl">
                        <Button
                            onClick={handleAbandonCancel}
                            variant="subtle"
                        >
                            {t`No, keep me here`}
                        </Button>
                        <Button
                            onClick={handleAbandonConfirm}
                            variant="outline"
                            color="gray"
                            loading={abandonOrderMutation.isPending}
                        >
                            {t`Yes, cancel my order`}
                        </Button>
                    </Group>
                </div>
            </Modal>
        </CheckoutThemeProvider>
    );
}

export default Checkout;
