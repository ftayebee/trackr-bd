import { claim, release, wasSent } from "../models/sent-event.server";
import { getShop } from "../models/settings.server";
import { fetchOrder, isNewCustomer, type AdminLike } from "./admin-queries.server";
import { forward } from "./forward.server";
import type { Deps } from "./orders.server";

/** The real things a webhook handler works with, for one shop's Admin API client. */
export function webhookDeps(admin: AdminLike): Deps {
  return {
    getShop,
    claim,
    release,
    wasSent,
    // One line per webhook in the container log: what to look at when a merchant asks where a purchase went.
    log: (line) => console.log(line),
    forward: (url, body, opt) => forward(url, body, opt),
    isNewCustomer: (order) => isNewCustomer(admin, order),
    fetchOrder: (orderId) => fetchOrder(admin, orderId),
    now: () => Date.now(),
  };
}
