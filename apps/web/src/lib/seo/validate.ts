/**
 * Checks structured data against what search engines need of each type (K-3-15, 12 §3.2), so a
 * mistake fails a test rather than a search engine's report. It covers the types Marketeka writes;
 * the engines' own testing tools stay the final word (12 §3.2 [NV]).
 *
 * Returns the problems found, one sentence each; none means valid.
 */
const SCHEMA = "https://schema.org";
const CONDITIONS = ["NewCondition", "UsedCondition", "RefurbishedCondition", "DamagedCondition"].map((c) => `${SCHEMA}/${c}`);
const AVAILABILITY = ["InStock", "SoldOut", "OutOfStock", "Discontinued"].map((a) => `${SCHEMA}/${a}`);

type Thing = Record<string, unknown>;

function isUrl(value: unknown): boolean {
  return typeof value === "string" && /^https?:\/\/[^\s/]+\/?\S*$/.test(value);
}

function text(value: unknown): boolean {
  return typeof value === "string" && value.trim() !== "";
}

function listItems(thing: Thing, where: string, problems: string[]): Thing[] {
  const items = thing.itemListElement;
  if (!Array.isArray(items) || items.length === 0) {
    problems.push(`${where}: itemListElement is empty`);
    return [];
  }
  return items as Thing[];
}

function check(thing: Thing, where: string, problems: string[]): void {
  if (thing["@context"] !== SCHEMA) problems.push(`${where}: @context is not ${SCHEMA}`);
  const type = thing["@type"];

  switch (type) {
    case "Product": {
      if (!text(thing.name)) problems.push(`${where}: a Product needs a name`);
      if (!isUrl(thing.url)) problems.push(`${where}: a Product needs its absolute url`);
      if (thing.image !== undefined && !(Array.isArray(thing.image) && thing.image.every(isUrl))) problems.push(`${where}: image must be absolute urls`);
      const offer = thing.offers as Thing | undefined;
      if (offer !== undefined) {
        if (offer["@type"] !== "Offer") problems.push(`${where}: offers must be an Offer`);
        if (typeof offer.price !== "number" || offer.price < 0 || !Number.isInteger(offer.price)) problems.push(`${where}: an Offer's price must be whole rupees`);
        if (typeof offer.priceCurrency !== "string" || !/^[A-Z]{3}$/.test(offer.priceCurrency)) problems.push(`${where}: priceCurrency must be ISO 4217`);
        if (!AVAILABILITY.includes(String(offer.availability))) problems.push(`${where}: availability must be a schema.org ItemAvailability`);
        if (offer.itemCondition !== undefined && !CONDITIONS.includes(String(offer.itemCondition))) problems.push(`${where}: itemCondition must be a schema.org OfferItemCondition`);
        const seller = offer.seller as Thing | undefined;
        if (seller !== undefined && (!["Person", "Organization"].includes(String(seller["@type"])) || !text(seller.name))) problems.push(`${where}: a seller is a named Person or Organization`);
      }
      break;
    }
    case "BreadcrumbList": {
      const items = listItems(thing, where, problems);
      items.forEach((item, i) => {
        if (item["@type"] !== "ListItem" || item.position !== i + 1) problems.push(`${where}: breadcrumb step ${i + 1} is out of order`);
        if (!text(item.name)) problems.push(`${where}: breadcrumb step ${i + 1} has no name`);
        if (i < items.length - 1 && !isUrl(item.item)) problems.push(`${where}: breadcrumb step ${i + 1} needs an absolute link`);
      });
      break;
    }
    case "ItemList": {
      let last = 0;
      listItems(thing, where, problems).forEach((item, i) => {
        if (item["@type"] !== "ListItem" || typeof item.position !== "number" || item.position <= last) problems.push(`${where}: list item ${i + 1} is out of order`);
        last = typeof item.position === "number" ? item.position : last;
        if (!isUrl(item.url)) problems.push(`${where}: list item ${i + 1} needs an absolute url`);
      });
      break;
    }
    case "WebSite": {
      if (!text(thing.name) || !isUrl(thing.url)) problems.push(`${where}: a WebSite needs a name and an absolute url`);
      const action = thing.potentialAction as Thing | undefined;
      const target = (action?.target as Thing | undefined)?.urlTemplate;
      if (action?.["@type"] !== "SearchAction" || typeof target !== "string" || !target.includes("{search_term_string}") || action["query-input"] !== "required name=search_term_string") {
        problems.push(`${where}: the SearchAction needs a urlTemplate with {search_term_string} and its query-input`);
      }
      break;
    }
    case "Organization":
      if (!text(thing.name) || !isUrl(thing.url)) problems.push(`${where}: an Organization needs a name and an absolute url`);
      break;
    default:
      problems.push(`${where}: @type ${String(type)} is not one Marketeka writes`);
  }
}

export function structuredDataProblems(things: Thing[]): string[] {
  const problems: string[] = [];
  things.forEach((thing, i) => check(thing, `#${i + 1} ${String(thing["@type"])}`, problems));
  return problems;
}
