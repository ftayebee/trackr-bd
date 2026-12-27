import { Prisma } from "@prisma/client";
import prisma from "../db.server";

/**
 * Take the right to send an event (for example `purchase:5512`) for a shop. False when it was already taken:
 * the event has been sent, or another request is sending it now.
 */
export async function claim(shop: string, key: string): Promise<boolean> {
  try {
    await prisma.sentEvent.create({ data: { shop, key } });
    return true;
  } catch (error) {
    if (error instanceof Prisma.PrismaClientKnownRequestError && error.code === "P2002") return false;
    throw error;
  }
}

/** Give a claim back after a failed delivery, so Shopify's retry can send the event. */
export async function release(shop: string, key: string): Promise<void> {
  await prisma.sentEvent.deleteMany({ where: { shop, key } });
}
