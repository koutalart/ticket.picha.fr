import {t, Trans} from "@lingui/macro";
import {
    ActionIcon,
    Anchor,
    Button,
    Collapse,
    Group,
    Input,
    Modal,
    Spoiler,
    TextInput,
    UnstyledButton
} from "@mantine/core";
import {useNavigate, useParams, useSearchParams} from "react-router";
import {useMutation, useQueryClient} from "@tanstack/react-query";
import {notifications} from "@mantine/notifications";
import {
    orderClientPublic,
    ProductFormPayload,
    ProductFormValue,
    ProductPriceQuantityFormValue
} from "../../../../api/order.client.ts";
import {getOrderTrackingContext, getQrLinkCode} from "../../../../utilites/qrAttribution.ts";
import {getContactCode} from "../../../../utilites/contactLinkAttribution.ts";
import {useForm} from "@mantine/form";
import {range, useInputState, useResizeObserver} from "@mantine/hooks";
import React, {useEffect, useMemo, useRef, useState} from "react";
import {showError, showInfo, showSuccess} from "../../../../utilites/notifications.tsx";
import {addQueryStringToUrl, isObjectEmpty, removeQueryStringFromUrl} from "../../../../utilites/helpers.ts";
import {TieredPricing} from "./Prices/Tiered";
import classNames from 'classnames';
import '../../../../styles/widget/default.scss';
import {ProductAvailabilityMessage} from "../../../common/ProductPriceAvailability";
import {PoweredByFooter} from "../../../common/PoweredByFooter";
import {Event, Product, ProductCategory} from "../../../../types.ts";
import {
    categorySlug,
    filterProductCategories,
    PRODUCT_CATEGORY_QUERY_PARAMS
} from "../../../../utilites/productCategoryFilter.ts";
import {eventsClientPublic} from "../../../../api/event.client.ts";
import {promoCodeClientPublic} from "../../../../api/promo-code.client.ts";
import {IconChevronRight, IconLock, IconX} from "@tabler/icons-react"
import {getSessionIdentifier} from "../../../../utilites/sessionIdentifier.ts";
import {Constants} from "../../../../constants.ts";
import {applyRequiredProducts, isEnforceableRequiredProduct, isRequiredPerTicket} from "../../../../utilites/requiredProducts.ts";
import {clearWaitlistJoinedForEvent} from "../../../../hooks/useWaitlistJoined.ts";
import {withoutCheckoutRefundProtection} from "../../../../utilites/refundProtection.ts";
import {customDomainOrigin} from "../../../../utilites/urlHelper.ts";

const AFFILIATE_EXPIRY_DAYS = 30;

const sendHeightToIframeWidgets = () => {
    const height = document.documentElement.scrollHeight;
    const widgetHeight = document.querySelector('.hi-product-widget-container')?.getBoundingClientRect().height || 0;
    const urlParams = new URLSearchParams(window.location.search);
    const iframeId = urlParams.get('iframeId');

    const finalHeight = Math.max(height, widgetHeight);

    if (!iframeId) {
        return;
    }

    window.parent.postMessage({
        type: 'resize',
        height: finalHeight,
        iframeId: iframeId
    }, '*');
};

interface SelectProductsProps {
    event: Event;
    promoCodeValid?: boolean;
    promoCode?: string;
    backgroundType?: 'COLOR' | 'MIRROR_COVER_IMAGE';
    colors?: {
        primary?: string;
        primaryText?: string;
        secondary?: string;
        secondaryText?: string;
        background?: string;
        bodyBackground?: string;
    },
    padding?: string;
    continueButtonText?: string;
    widgetMode?: 'preview' | 'normal' | 'embedded';
    showPoweredBy?: boolean;
    onCodeApplied?: (code: string, eventWithCode: Event) => boolean;
}

const SelectProducts = (props: SelectProductsProps) => {
    const params = useParams();
    const eventId = params.eventId ?? (props.event?.id ? String(props.event.id) : undefined);
    const queryClient = useQueryClient();
    const navigate = useNavigate();

    const promoRef = useRef<HTMLInputElement>(null);
    const [showPromoCodeInput, setShowPromoCodeInput] = useInputState<boolean>(false);
    const [event, setEvent] = useState(props.event);
    const [orderInProcessOverlayVisible, setOrderInProcessOverlayVisible] = useState(false);
    const [resizeRef, resizeObserverRect] = useResizeObserver();
    const [collapsedProducts, setCollapsedProducts] = useState<{ [key: number]: boolean }>({});
    const [affiliateCode, setAffiliateCode] = useState<string | null>(null);

    useEffect(() => sendHeightToIframeWidgets(), [resizeObserverRect.height]);

    useEffect(() => {
        const storageKey = 'affiliate_code_' + eventId;

        const now = Date.now();
        const affiliateCodeFromUrl = new URLSearchParams(window.location.search).get('aff');

        if (affiliateCodeFromUrl) {
            const data = {code: affiliateCodeFromUrl, timestamp: now};
            localStorage.setItem(storageKey, JSON.stringify(data));
            setAffiliateCode(affiliateCodeFromUrl);
            return;
        }

        const storedData = localStorage.getItem(storageKey);
        if (storedData) {
            try {
                const parsed = JSON.parse(storedData);
                const ageInDays = (now - parsed.timestamp) / (1000 * 60 * 60 * 24);
                if (ageInDays <= AFFILIATE_EXPIRY_DAYS) {
                    setAffiliateCode(parsed.code);
                } else {
                    localStorage.removeItem(storageKey);
                }
            } catch {
                localStorage.removeItem(storageKey);
            }
        }
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined' || !eventId) return;
        const clearWaitlist = new URLSearchParams(window.location.search).get('clear_waitlist');
        if (clearWaitlist === 'true') {
            clearWaitlistJoinedForEvent(eventId);
            removeQueryStringFromUrl('clear_waitlist');
        }
    }, [eventId]);

    useEffect(() => {
        form.setFieldValue('affiliate_code', affiliateCode || null);
    }, [affiliateCode]);

    const form = useForm<ProductFormPayload>({
        initialValues: {
            products: undefined,
            promo_code: props.promoCodeValid ? props.promoCode || null : null,
            affiliate_code: affiliateCode || null,
            session_identifier: undefined,
        },
    });

    const productMutation = useMutation({
        mutationFn: (orderData: ProductFormPayload) => orderClientPublic.create(Number(eventId), {
            ...orderData,
            qr_link_code: getQrLinkCode(),
            contact_code: getContactCode(),
            tracking_context: getOrderTrackingContext(),
        }),

        onSuccess: (data) => queryClient.invalidateQueries()
            .then(() => {
                const url = '/checkout/' + eventId + '/' + data.data.short_id + '/details' + '?session_identifier=' + data.data.session_identifier;
                if (props.widgetMode === 'embedded') {
                    window.open(
                        (customDomainOrigin(event?.organizer) ?? '') + url + '&utm_source=embedded_widget',
                        '_blank'
                    );
                    setOrderInProcessOverlayVisible(true);
                    return;
                }

                return navigate(url);
            }),

        onError: (error: any) => {
            if (error?.response?.data?.errors) {
                form.setErrors(error.response.data.errors);
            }

            notifications.show({
                message: error.response.data.errors?.products[0] || t`Unable to create product. Please check your details`,
                color: 'red',
            });
        }
    });

    const promoCodeEventRefetchMutation = useMutation({
        mutationFn: async (promoCode: string | null) => {
            if (promoCode) {
                const validPromoCode = await promoCodeClientPublic.validateCode(
                    eventId,
                    promoCode
                );

                if (!validPromoCode.valid) {
                    showError(isInvitationCode ? t`That invitation code is invalid` : t`That promo code is invalid`);
                    return;
                }
            }

            const eventWithPromoCodeApplied = await eventsClientPublic.findByID(
                eventId,
                promoCode
            );

            if (promoCode && props.onCodeApplied?.(promoCode, eventWithPromoCodeApplied.data)) {
                return;
            }

            setEvent(eventWithPromoCodeApplied.data);

            if (promoCode) {
                form.setFieldValue("promo_code", promoCode);
            } else {
                form.setFieldValue("promo_code", null);
                setShowPromoCodeInput(false)
                removeQueryStringFromUrl('promo_code');
            }
        },
    });

    const productCategories = useMemo(
        () => withoutCheckoutRefundProtection(event?.product_categories || []),
        [event?.product_categories]
    );
    const [searchParams] = useSearchParams();
    const requestedCategory = PRODUCT_CATEGORY_QUERY_PARAMS.map(param => searchParams.get(param)).find(Boolean);
    const visibleCategories = filterProductCategories(productCategories, requestedCategory);
    const isCategoryFiltered = visibleCategories.length < productCategories.length;
    const chooseCategoryFirst = !!event?.settings?.choose_category_first;
    const choosableCategories = productCategories.filter(category => (category.products?.length ?? 0) > 0);
    const categoryChoiceEnabled = chooseCategoryFirst && choosableCategories.length >= 2;
    const showCategoryChoice = categoryChoiceEnabled && !isCategoryFiltered;
    const clearSelectedQuantities = () => {
        if (!form.values.products?.length) {
            return;
        }
        form.setFieldValue('products', form.values.products.map(productValue => ({
            ...productValue,
            quantities: productValue.quantities.map(quantityValue => ({...quantityValue, quantity: 0})),
        })));
    };
    // The app scroll manager scrolls to the top on every navigation without a hash:
    // keeping #tickets in the URL makes it scroll to the ticket section instead.
    const goToTickets = (next: URLSearchParams, replace = false) => {
        const search = next.toString();
        navigate({search: search ? `?${search}` : '', hash: '#tickets'}, {replace, preventScrollReset: true});
    };
    const selectCategory = (category: ProductCategory) => {
        const next = new URLSearchParams(searchParams);
        PRODUCT_CATEGORY_QUERY_PARAMS.forEach(param => next.delete(param));
        next.set(PRODUCT_CATEGORY_QUERY_PARAMS[0], categorySlug(category.name));
        clearSelectedQuantities();
        goToTickets(next);
    };
    const showAllCategories = () => {
        const next = new URLSearchParams(searchParams);
        PRODUCT_CATEGORY_QUERY_PARAMS.forEach(param => next.delete(param));
        if (categoryChoiceEnabled) {
            clearSelectedQuantities();
        }
        goToTickets(next, true);
    };
    const productAreAvailable = productCategories && productCategories.some(category => !!category?.products?.length);
    const products: Product[] = productCategories.reduce((acc: Product[], category) => acc.concat(category.products ?? []), []);

    const selectedProductQuantitySum = useMemo(() => {
        let total = 0;
        form.values.products?.forEach(({quantities}) => {
            quantities?.forEach(({quantity}) => {
                total += Number(quantity);
            });
        });

        return total;
    }, [form.values.products]);

    useEffect(() => {
        if (form.values.promo_code) {
            const promo_code = form.values.promo_code;
            showSuccess(t`Promo ${promo_code} code applied`);
            addQueryStringToUrl('promo_code', promo_code);
        }
    }, [form.values.promo_code])

    useEffect(() => {
        if (typeof props.promoCodeValid !== 'undefined') {
            if (!props.promoCodeValid) {
                showError(t`That promo code is invalid`);
                removeQueryStringFromUrl('promo_code');
            }
        }
    }, [props.promoCodeValid])

    const populateFormValue = () => {
        const productValues: Array<ProductFormValue> = [];
        products?.forEach(product => {
            const quantitiesValues: Array<ProductPriceQuantityFormValue> = [];

            const existingProduct = form.values.products?.find(p => p.product_id === product.id);

            product.prices?.forEach(priceQuantity => {
                const existingQuantity = existingProduct?.quantities?.find(q => q.price_id === priceQuantity.id)?.quantity || 0;

                quantitiesValues.push({
                    quantity: existingQuantity,
                    price_id: Number(priceQuantity.id),
                    price: product.type === 'DONATION' ? Number(priceQuantity.price) : undefined,
                });
            });

            if (quantitiesValues.length === 0) {
                quantitiesValues.push({
                    quantity: 0,
                    price_id: 0,
                    price: 0,
                });
            }

            productValues.push({
                product_id: Number(product.id),
                quantities: quantitiesValues,
            });
        });

        if (JSON.stringify(form.values.products) !== JSON.stringify(productValues)) {
            form.setFieldValue("products", productValues);
        }
    };

    useEffect(populateFormValue, [productCategories]);

    const singleSelection = !!event?.settings?.single_product_per_order;

    const formIndexOfProduct = (productId: number | undefined) => products.findIndex(p => p.id === productId);

    const selectSinglePrice = (productFormIndex: number, priceIndex: number) => {
        const nextProducts = (form.values.products ?? []).map((productValue, pIndex) => ({
            ...productValue,
            quantities: productValue.quantities.map((quantityValue, qIndex) => ({
                ...quantityValue,
                quantity: pIndex === productFormIndex && qIndex === priceIndex ? 1 : 0,
            })),
        }));
        form.setFieldValue('products', nextProducts);
    };

    const visibleProducts: Product[] = visibleCategories.reduce((acc: Product[], category) => acc.concat(category.products ?? []), []);
    const selectableOptions = visibleProducts.flatMap(product => (product.is_available && !product.is_sold_out)
        ? (product.prices ?? [])
            .map((price, priceIndex) => ({product, price, priceIndex}))
            .filter(({price}) => price.is_available)
        : []);

    useEffect(() => {
        if (!singleSelection || !form.values.products?.length || selectedProductQuantitySum > 0 || selectableOptions.length !== 1) {
            return;
        }
        const [only] = selectableOptions;
        selectSinglePrice(formIndexOfProduct(only.product.id), only.priceIndex);
    }, [singleSelection, form.values.products?.length, selectableOptions.length, requestedCategory]);

    useEffect(() => {
        if (singleSelection) {
            return;
        }
        const nextProducts = applyRequiredProducts(products, form.values.products);
        if (nextProducts !== form.values.products) {
            form.setFieldValue('products', nextProducts);
        }
    }, [form.values.products, singleSelection]);

    const handleProductSelection = (values: Omit<ProductFormPayload, "session_identifier">) => {
        if (values && selectedProductQuantitySum > 0) {
            productMutation.mutate({
                ...values,
                session_identifier: getSessionIdentifier()
            });
        } else {
            showInfo(t`Please select at least one product`);
        }
    };

    const promoCodeKind = event?.promo_code_kind;
    const isInvitationCode = promoCodeKind === 'INVITATION';
    const codeQuestionLabel = isInvitationCode ? t`Have an invitation code?` : t`Have a promo code?`;
    const showFeaturedCodeEntry = !form.values.promo_code
        && (isInvitationCode || (promoCodeKind === 'DISCOUNT' && selectableOptions.length === 0));
    const showPromoCodeLink = promoCodeKind !== 'NONE' && !showFeaturedCodeEntry;

    const handleApplyPromoCode = () => {
        const promoCode = promoRef.current?.value;
        if (promoCode && promoCode.length >= 3) {
            promoCodeEventRefetchMutation.mutate(promoCode);
        } else {
            showError(t`Sorry, this promo code is not recognized`);
        }
    }

    const isButtonDisabled = productMutation.isPending
        || !productAreAvailable
        || selectedProductQuantitySum === 0
        || props.widgetMode === 'preview'
        || products?.every(product => product.is_sold_out);

    return (
        <div className={classNames('hi-product-widget-container', {'hi-has-sticky-footer': props.widgetMode !== 'embedded'})}
             ref={resizeRef}
             style={{
                 '--widget-background-color': props.colors?.background,
                 '--widget-primary-color': props.colors?.primary,
                 '--widget-primary-text-color': props.colors?.primaryText,
                 '--widget-secondary-color': props.colors?.secondary,
                 '--widget-secondary-text-color': props.colors?.secondaryText,
                 '--widget-padding': props?.padding,
             } as React.CSSProperties}>
            {!productAreAvailable && (
                <div className={classNames(['hi-no-products'])}>
                    <p className={classNames(['hi-no-products-message'])}>
                        {t`There are no products available for this event`}
                    </p>
                </div>
            )}
            {orderInProcessOverlayVisible && (
                <Modal
                    withCloseButton={false}
                    opened={true}
                    onClose={() => setOrderInProcessOverlayVisible(false)}
                    styles={{
                        body: {
                            padding: '30px 24px'
                        },
                        content: {
                            borderRadius: '8px',
                            backgroundColor: props.colors?.background || 'white'
                        }
                    }}
                >
                    <div style={{
                        textAlign: 'center',
                        display: 'flex',
                        flexDirection: 'column',
                        alignItems: 'center',
                        gap: '16px',
                        color: props.colors?.primaryText || 'inherit'
                    }}>
                        <div style={{width: '100%'}}>
                            <h3 style={{
                                margin: '0 0 12px 0',
                                fontSize: '20px',
                                fontWeight: '600',
                                color: props.colors?.primaryText || 'inherit'
                            }}>
                                {t`Please continue in the new tab`}
                            </h3>

                            <p style={{
                                margin: '0 0 20px 0',
                                fontSize: '15px',
                                lineHeight: '1.5',
                                color: props.colors?.primaryText || 'inherit'
                            }}>
                                {t`If a new tab did not open automatically, please click the button below to continue to checkout.`}
                            </p>

                            <Button
                                component="a"
                                href={'/checkout/' + eventId + '/' + productMutation.data?.data.short_id + '/details' + '?session_identifier=' + productMutation.data?.data.session_identifier}
                                target={'_blank'}
                                rel={'noopener noreferrer'}
                                fullWidth
                                size="md"
                                styles={{
                                    root: {
                                        backgroundColor: props.colors?.secondary || 'var(--primary-color, #228be6)',
                                        color: props.colors?.secondaryText || 'var(--accent-contrast, white)',
                                        fontWeight: 600,
                                        marginBottom: '12px',
                                        '&:hover': {
                                            backgroundColor: props.colors?.secondary || 'var(--primary-color, #1c7ed6)',
                                            filter: 'brightness(0.95)',
                                        }
                                    }
                                }}
                            >
                                {t`Continue to Checkout`}
                            </Button>

                            <Button
                                onClick={() => setOrderInProcessOverlayVisible(false)}
                                variant={'subtle'}
                                size={'sm'}
                                styles={{
                                    root: {
                                        color: props.colors?.primaryText || 'var(--primary-color, #228be6)',
                                        '&:hover': {
                                            backgroundColor: 'transparent',
                                            textDecoration: 'underline'
                                        }
                                    }
                                }}
                            >
                                {t`Dismiss this message`}
                            </Button>
                        </div>
                    </div>
                </Modal>
            )}
            {(event && productAreAvailable && showCategoryChoice) && (
                <div className={'hi-category-choice'}>
                    {choosableCategories.map((category) => (
                        <button
                            type="button"
                            key={category.id}
                            className={'hi-category-choice-button'}
                            onClick={() => selectCategory(category)}
                        >
                            {category.selection_label || t`Register: ${category.name}`}
                        </button>
                    ))}
                </div>
            )}
            {(event && productAreAvailable && !showCategoryChoice) && (
                <form target={'__blank'} onSubmit={form.onSubmit(handleProductSelection as any)}>
                    <Input type={'hidden'} {...form.getInputProps('promo_code')} />
                    <Input type={'hidden'} {...form.getInputProps('affiliate_code')} />
                    {isCategoryFiltered && (
                        <button type="button" className={'hi-product-category-show-all'} onClick={showAllCategories}>
                            {categoryChoiceEnabled ? t`Change path` : t`See all tickets`}
                        </button>
                    )}
                    <div className={'hi-product-category-rows'}>
                        {visibleCategories.map((category) => {
                            return (
                                <div className={'hi-product-category-row'} key={category.id}>
                                    <h2 className={'hi-product-category-title'} style={category.description ? {
                                        marginBottom: '0px'
                                    } : {}}>
                                        {category.name}
                                    </h2>
                                    {category.description && (
                                        <div className={'hi-product-category-description'}>
                                            <Spoiler maxHeight={500} showLabel={t`Show more`} hideLabel={t`Hide`}>
                                                <div dangerouslySetInnerHTML={{__html: category.description}}/>
                                            </Spoiler>
                                        </div>
                                    )}
                                    <div className={'hi-product-rows'}>
                                        {category.products?.length === 0 && (
                                            <div className={'hi-no-products'}>
                                                <p className={'hi-no-products-message'}>
                                                    {category.no_products_message || t`There are no products available in this category`}
                                                </p>
                                            </div>
                                        )}

                                        {(category.products) && category.products.map((product) => {
                                            const currentProductIndex = formIndexOfProduct(product.id);
                                            const quantityRange = range(product.min_per_order || 1, product.max_per_order || 25)
                                                .map((n) => n.toString());
                                            quantityRange.unshift("0");

                                            const isRequiredProduct = !singleSelection && isEnforceableRequiredProduct(product);
                                            const isProductCollapsed = collapsedProducts[Number(product.id)] ?? product.start_collapsed;
                                            const toggleCollapse = () => {
                                                setCollapsedProducts(prev => ({
                                                    ...prev,
                                                    [Number(product.id)]: !isProductCollapsed
                                                }));
                                            };

                                            return (
                                                <div key={product.id} className={classNames('hi-product-row', {
                                                    'hi-product-highlighted': product.is_highlighted,
                                                    'hi-product-unavailable': !product.is_available || product.is_sold_out,
                                                })}>
                                                    {product.is_highlighted && product.highlight_message && (
                                                        <div className={'hi-product-highlight-message'}>
                                                            {product.highlight_message}
                                                        </div>
                                                    )}
                                                    <div className={'hi-title-row'}>
                                                        <UnstyledButton variant={'transparent'}
                                                                        className={'hi-product-title'}
                                                                        onClick={toggleCollapse}
                                                        >
                                                            <h3>
                                                                {product.title}
                                                            </h3>
                                                            <div className={'hi-product-title-metadata'}>
                                                                {isRequiredProduct && (
                                                                    <span className={'hi-product-required-badge'}>
                                                                        {t`Included by default`}
                                                                    </span>
                                                                )}
                                                                {(product.is_available && !!product.quantity_available) && (
                                                                    <>
                                                                        {product.quantity_available === Constants.INFINITE_TICKETS && (
                                                                            <Trans>
                                                                                Unlimited available
                                                                            </Trans>
                                                                        )}
                                                                        {product.quantity_available !== Constants.INFINITE_TICKETS && (
                                                                            <Trans>
                                                                                {product.quantity_available} available
                                                                            </Trans>
                                                                        )}
                                                                    </>
                                                                )}

                                                                {(!product.is_available && product.type === 'TIERED') && (
                                                                    <ProductAvailabilityMessage product={product}
                                                                                                event={event}/>
                                                                )}

                                                                <span className={`hi-product-collapse-arrow`}>
                                                                <IconChevronRight
                                                                    className={isProductCollapsed ? "" : "open"}/>
                                                                </span>
                                                            </div>
                                                        </UnstyledButton>
                                                    </div>
                                                    <Collapse transitionDuration={100} in={!isProductCollapsed}
                                                              className={'hi-product-content'} hidden={isProductCollapsed}>
                                                        <div className={'hi-price-tiers-rows'}>
                                                            <TieredPricing
                                                                productIndex={currentProductIndex}
                                                                event={event}
                                                                product={product}
                                                                form={form}
                                                                singleSelection={singleSelection}
                                                                onSelectPrice={(priceIndex) => selectSinglePrice(currentProductIndex, priceIndex)}
                                                                isQuantityLocked={isRequiredProduct}
                                                            />
                                                            {isRequiredProduct && (
                                                                <div className={'hi-product-required-hint'}>
                                                                    {isRequiredPerTicket(product)
                                                                        ? t`Added automatically, one per ticket.`
                                                                        : t`Added automatically to every order with a ticket.`}
                                                                </div>
                                                            )}
                                                        </div>

                                                        {product.max_per_order && !isRequiredProduct && form.values.products && isObjectEmpty(form.errors) && (form.values.products[currentProductIndex]?.quantities.reduce((acc, {quantity}) => acc + Number(quantity), 0) > product.max_per_order) && (
                                                            <div className={'hi-product-quantity-error'}>
                                                                <Trans>The maximum number of products
                                                                    for {product.title}
                                                                    is {product.max_per_order}</Trans>
                                                            </div>
                                                        )}

                                                        {form.errors[`products.${currentProductIndex}`] && (
                                                            <div className={'hi-product-quantity-error'}>
                                                                {form.errors[`products.${currentProductIndex}`]}
                                                            </div>
                                                        )}

                                                        {product.description && (
                                                            <div
                                                                className={'hi-product-description-row'}>
                                                                <Spoiler maxHeight={87} showLabel={t`Show more`}
                                                                         hideLabel={t`Hide`}>
                                                                    <div dangerouslySetInnerHTML={{
                                                                        __html: product.description
                                                                    }}/>
                                                                </Spoiler>
                                                            </div>
                                                        )}
                                                    </Collapse>
                                                </div>
                                            )
                                        })}
                                    </div>
                                </div>
                            )
                        })}
                    </div>

                    {showFeaturedCodeEntry && (
                        <div className={'hi-code-entry-featured'}>
                            <label className={'hi-code-entry-title'} htmlFor={'hi-code-entry-input'}>
                                {codeQuestionLabel}
                            </label>
                            {isInvitationCode && (
                                <p className={'hi-code-entry-help'}>
                                    {t`Enter the code you received to access your invitation.`}
                                </p>
                            )}
                            <div className={'hi-code-entry-row'}>
                                <TextInput id={'hi-code-entry-input'} classNames={{input: 'hi-promo-code-input'}}
                                           autoComplete={'off'} autoCapitalize={'off'} mb={0} ref={promoRef}
                                           onKeyDown={(keyEvent) => {
                                               if (keyEvent.key === 'Enter') {
                                                   keyEvent.preventDefault();
                                                   handleApplyPromoCode();
                                               }
                                           }}/>
                                <Button type={'button'} className={'hi-apply-promo-code-button'}
                                        loading={promoCodeEventRefetchMutation.isPending}
                                        onClick={handleApplyPromoCode}>
                                    {t`Validate`}
                                </Button>
                            </div>
                        </div>
                    )}

                    <div className={classNames('hi-footer-row', {'hi-footer-sticky': props.widgetMode !== 'embedded'})}>
                        {event?.settings?.product_page_message && (
                            <div dangerouslySetInnerHTML={{
                                __html: event.settings.product_page_message.replace(/\n/g, '<br/>')
                            }} className={'hi-product-page-message'}/>
                        )}
                        <Button disabled={isButtonDisabled} fullWidth className={'hi-continue-button'}
                                type={"submit"}
                                loading={productMutation.isPending}>
                            {props.continueButtonText || event?.settings?.continue_button_text || t`Continue`}
                        </Button>
                        <p className={'hi-checkout-reassurance'}>
                            <IconLock size={12}/>
                            {event?.organizer?.name
                                ? t`Secure payment, e-ticket sent by e-mail right after your order. Official ticketing of ${event.organizer.name}.`
                                : t`Secure payment, e-ticket sent by e-mail right after your order.`}
                        </p>
                    </div>
                </form>
            )}
            <div className={'hi-promo-code-row'}>
                {(showPromoCodeLink && !showPromoCodeInput && !form.values.promo_code) && (
                    <Anchor className={'hi-have-a-promo-code-link'} underline={'always'}
                            onClick={() => setShowPromoCodeInput(true)}>
                        {codeQuestionLabel}
                    </Anchor>
                )}
                {form.values.promo_code && (
                    <div className={'hi-promo-code-applied'}>
                        <span><b>{form.values.promo_code}</b> {t`applied`}</span>
                        <ActionIcon
                            className={'hi-promo-code-applied-remove-icon-button'}
                            variant="transparent"
                            aria-label={t`remove`}
                            title={t`Remove`}
                            onClick={() => {
                                promoCodeEventRefetchMutation.mutate(null)
                            }}
                        >
                            <IconX stroke={1.5} size={20}/>
                        </ActionIcon>
                    </div>
                )}

                {(showPromoCodeLink && showPromoCodeInput && !form.values.promo_code) && (
                    <Group className={'hi-promo-code-input-wrapper'} wrap={'nowrap'} gap={'20px'}>
                        {/* eslint-disable-next-line @typescript-eslint/ban-ts-comment */}
                        {/*@ts-ignore*/}
                        <TextInput autoFocus classNames={{input: 'hi-promo-code-input'}} onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                handleApplyPromoCode();
                            }
                        }} mb={0} ref={promoRef}/>
                        <Button disabled={promoCodeEventRefetchMutation.isPending}
                                className={'hi-apply-promo-code-button'} variant={'outline'}
                                onClick={handleApplyPromoCode}>
                            {t`Apply Promo Code`}
                        </Button>
                        <ActionIcon
                            className={'hi-close-promo-code-input-button'}
                            variant="transparent"
                            aria-label={t`close`}
                            title={t`Close`}
                            onClick={() => setShowPromoCodeInput(false)}
                        >
                            <IconX stroke={1.5} size={20}/>
                        </ActionIcon>
                    </Group>
                )}
            </div>

            {(props.showPoweredBy ?? true) && (
                <PoweredByFooter style={{
                    'color': props.colors?.primaryText || '#000',
                }}/>
            )}
        </div>
    );
}

export default SelectProducts;
