import prisma from "../../app/db.server";

/** Empty every table the app writes to. */
export async function resetDb(): Promise<void> {
  await prisma.sentEvent.deleteMany();
  await prisma.shopSettings.deleteMany();
  await prisma.session.deleteMany();
}

export { prisma };
