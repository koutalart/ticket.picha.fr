import {Event, Order} from "../../types.ts";

export const orderTicketCount = (order?: Order, event?: Event): number | undefined => {
    if (!order?.order_items?.length) {
        return undefined;
    }
    const products = (event?.product_categories ?? []).flatMap(category => category.products ?? []);
    const protectionIds = new Set(products.filter(product => product.is_refund_protection).map(product => Number(product.id)));
    return order.order_items
        .filter(item => !protectionIds.has(Number(item.product_id)))
        .reduce((sum, item) => sum + Number(item.quantity || 0), 0);
};
