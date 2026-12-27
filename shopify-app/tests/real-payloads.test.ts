// Orders and refunds as Shopify really sends them: read back from the dev store after the live run, with
// everything that identifies a browser or a checkout replaced. The shopper is the test one typed into checkout.
import { describe, expect, test } from "vitest";
import { fromRestOrder, orderBody, refundBody } from "../shared/order";
import { DEFAULT_SETTINGS } from "../shared/settings";
import cancelledOrder from "./fixtures/real/order-cancelled.json";
import order from "./fixtures/real/order.json";
import cancelledRefund from "./fixtures/real/refund-cancelled.json";
import refund from "./fixtures/real/refund.json";

const opt = { settings: DEFAULT_SETTINGS, shopCountry: "BD" };

describe("a real cash on delivery order", () => {
  test("becomes the purchase the live run sent", () => {
    const body = orderBody(fromRestOrder(order)!, "purchase", { ...opt, newCustomer: true }) as any;
    expect(body.event_id).toBe("purchase_19279926427725");
    expect(body.ecommerce).toMatchObject({
      transaction_id: "19279926427725",
      value: 2729.9,
      tax: 0,
      shipping: 1400,
      currency: "BDT",
      discount_amount: 0,
    });
    expect(body.ecommerce.items).toEqual([
      {
        item_name: "The Multi-managed Snowboard",
        item_brand: "Multi-managed Vendor",
        item_id: "68583879639117",
        item_sku: "sku-managed-1",
        price: 629.95,
        discount: 0,
        quantity: 1,
        index: 1,
      },
      {
        item_name: "The Complete Snowboard",
        item_brand: "Snowboard Vendor",
        item_id: "68583878885453",
        price: 699.95,
        discount: 0,
        item_variant: "Powder",
        quantity: 1,
        index: 2,
      },
    ]);
    expect(body.user_data).toMatchObject({
      customer_id: "31531573313613",
      billing_email: "shopper@example.com",
      billing_phone: "8801711000000",
      billing_country: "BD",
      shipping_city: "Dhaka",
      new_customer: "true",
    });
    expect(body.page_location).toBe("https://trackr-bd-test.myshopify.com/checkout");
  });

  test("carries the shopper's cookies from the cart's private attribute", () => {
    const body = orderBody(fromRestOrder(order)!, "purchase", opt) as any;
    expect(order.note_attributes.map((a) => a.name)).toEqual(["__trackr_cookies"]);
    expect(body.cookies).toEqual({ _fbp: "fb.1.1798400000000.123456789", _ga: "GA1.1.111222333.1798400000" });
    expect(body.client_id).toBe("111222333.1798400000");
  });

  test("its refund of one item is that item at what went back", () => {
    const body = refundBody(fromRestOrder(order)!, refund, opt) as any;
    expect(body.event_id).toBe("refund_19279926427725-1125574705229");
    expect(body.ecommerce).toEqual({
      transaction_id: "19279926427725",
      value: 699.95,
      currency: "BDT",
      items: [
        {
          item_name: "The Complete Snowboard",
          item_brand: "Snowboard Vendor",
          item_id: "68583878885453",
          price: 699.95,
          discount: 0,
          item_variant: "Powder",
          quantity: 1,
          index: 1,
        },
      ],
    });
  });
});

describe("a real unpaid order that was cancelled", () => {
  // Shopify sends a refund for it although no money moved: the payment is voided, the item is restocked and
  // the shipping is given back as its own line. The purchase counted 2,099.95, so the refund takes all of it.
  test("refunds the whole sale, shipping included", () => {
    const o = fromRestOrder(cancelledOrder)!;
    expect(o.total).toBe(2099.95);
    expect(cancelledRefund.transactions.map((t) => t.kind)).toEqual(["void"]);

    const body = refundBody(o, cancelledRefund, opt) as any;
    expect(body.ecommerce.value).toBe(2099.95);
    expect(body.ecommerce.items).toHaveLength(1);
  });
});
