import { useEffect, type FormEvent } from "react";
import { useFetcher } from "react-router";
import { useAppBridge } from "@shopify/app-bridge-react";
import type { ActionResult } from "../services/admin-actions.server";

/**
 * React 18 writes a custom element's props as attributes, and writes `false` as the text "false", which the
 * element reads as set. So a boolean prop that is off must be left out.
 */
export function on(value: boolean): true | undefined {
  return value ? true : undefined;
}

/** Posts a settings form to its page's action and shows the answer's message as a toast. */
export function useSettingsForm() {
  const fetcher = useFetcher<ActionResult>();
  const shopify = useAppBridge();
  const result = fetcher.data;

  useEffect(() => {
    if (result?.message) shopify.toast.show(result.message);
  }, [result, shopify]);

  const onSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    fetcher.submit(event.currentTarget, { method: "post" });
  };

  return { fetcher, result, onSubmit, busy: fetcher.state !== "idle" };
}

/** What an action answered that the merchant must read: refused values and warnings. */
export function Notices({ result }: { result?: ActionResult }) {
  if (!result || (result.errors.length === 0 && result.warning === "")) return null;
  return (
    <s-stack gap="base">
      {result.errors.length > 0 && (
        <s-banner tone="critical" heading={result.ok ? undefined : "Not saved as entered"}>
          {result.errors.map((error) => (
            <s-paragraph key={error}>{error}</s-paragraph>
          ))}
        </s-banner>
      )}
      {result.warning !== "" && (
        <s-banner tone="warning">
          <s-paragraph>{result.warning}</s-paragraph>
        </s-banner>
      )}
    </s-stack>
  );
}
