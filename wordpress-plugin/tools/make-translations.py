"""Write the plugin's translation files from its source and the Bangla below.

    python -I wordpress-plugin/tools/make-translations.py

Writes trackr-bd/languages/trackr-bd.pot, trackr-bd-bn_BD.po and trackr-bd-bn_BD.mo. Fails, writing nothing,
when a string in the source has no Bangla here: add it to BN and run again. Bangla uses Latin digits, like the site;
product terms the docs keep in English (server URL, API key, webhook, Purchase, GTM, WooCommerce status names) stay
in English.
"""
import os
import re
import struct
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
PLUGIN = os.path.join(HERE, '..', 'trackr-bd')
LANGUAGES = os.path.join(PLUGIN, 'languages')

BN = {
    'Enter your Trackr BD server URL first.': 'আগে আপনার Trackr BD server URL লিখুন।',
    'Purchase or order paid processing or order paid completed or refund webhook is required.': 'Purchase, order paid processing, order paid completed অথবা refund, অন্তত একটি webhook চালু করতে হবে।',
    'An error occurred during data processing.': 'ডেটা প্রসেস করার সময় একটি সমস্যা হয়েছে।',
    'Some problem with Purchase webhook.': 'Purchase webhook-এ সমস্যা হয়েছে।',
    'Purchase webhook sent.': 'Purchase webhook পাঠানো হয়েছে।',
    'Some problem with order paid processing webhook.': 'Order paid processing webhook-এ সমস্যা হয়েছে।',
    'Order paid processing webhook sent.': 'Order paid processing webhook পাঠানো হয়েছে।',
    'Some problem with order paid completed webhook.': 'Order paid completed webhook-এ সমস্যা হয়েছে।',
    'Order paid completed webhook sent.': 'Order paid completed webhook পাঠানো হয়েছে।',
    'Some problem with Refund webhook.': 'Refund webhook-এ সমস্যা হয়েছে।',
    'Refund webhook sent.': 'Refund webhook পাঠানো হয়েছে।',
    'Data Layer': 'Data Layer',
    'Add ecommerce Data Layer events': 'Data Layer-এ ইকমার্স ইভেন্ট যোগ করুন',
    'This option only works with Woocommerce shops. Adds basic events and their data: Login, SignUp, ViewItem, AddToCart, BeginCheckout, Purchase.': 'এই অপশন শুধু WooCommerce শপে কাজ করে। মূল ইভেন্ট আর তাদের ডেটা যোগ করে: Login, SignUp, ViewItem, AddToCart, BeginCheckout, Purchase।',
    'Add user data to Data Layer events': 'Data Layer ইভেন্টে ইউজার ডেটা যোগ করুন',
    'All events for authorised users will have their personal details (name, surname, email, etc.) available. Their billing details will be available on the purchase event.': 'লগ-ইন করা ইউজারদের সব ইভেন্টে তাদের ব্যক্তিগত তথ্য (নাম, পদবি, ইমেইল ইত্যাদি) থাকবে। purchase ইভেন্টে তাদের বিলিং তথ্যও থাকবে।',
    'Decorate dataLayer event name': 'dataLayer ইভেন্টের নামে চিহ্ন যোগ করুন',
    "We will append '_trackr' to event names in your dataLayer to avoid potential conflicts and/or tag misfire with your existing events.": "আপনার আগের ইভেন্টের সাথে সংঘাত বা ট্যাগ ভুলভাবে চালু হওয়া এড়াতে dataLayer-এর ইভেন্ট নামের শেষে '_trackr' যোগ করা হবে।",
    'Track Contact Form 7 leads': 'Contact Form 7-এর লিড ট্র্যাক করুন',
    "Pushes generate_lead with the form name each time a Contact Form 7 message is sent. Errors and spam are not counted. With user data on, the visitor's email and phone are included.": 'Contact Form 7-এর মেসেজ সফলভাবে পাঠানো হলে ফর্মের নামসহ generate_lead ইভেন্ট যোগ করে। এরর আর স্প্যাম গোনা হয় না। ইউজার ডেটা চালু থাকলে ভিজিটরের ইমেইল আর ফোন নম্বরও থাকে।',
    'If a GTM tag also listens for wpcf7mailsent, remove it and trigger your lead tag on this event only, or each lead is counted twice.': 'কোনো GTM ট্যাগও যদি wpcf7mailsent শোনে, সেটা সরিয়ে লিড ট্যাগ শুধু এই ইভেন্টে চালান, নাহলে প্রতিটি লিড দুবার গোনা হবে।',
    'Forms that count as a lead. Select none to count every form, including new ones.': 'যে ফর্মগুলো লিড হিসেবে গোনা হবে। কোনোটি না বাছলে নতুন ফর্মসহ সব ফর্ম গোনা হবে।',
    'Tag serving path: use only the path shown in GTM, such as /abc123.': 'Tag serving path: শুধু GTM-এ দেখানো path লিখুন, যেমন /abc123।',
    'Tag serving path': 'Tag serving path',
    'In your server container, open Clients and the Google Tag Manager: Web Container client. If it shows a Tag serving path, copy it here. Leave it empty if there is none: GTM then loads from /gtm.js.': 'আপনার server container-এ Clients থেকে Google Tag Manager: Web Container client খুলুন। সেখানে Tag serving path থাকলে এখানে কপি করুন। না থাকলে খালি রাখুন: তখন GTM /gtm.js থেকে লোড হবে।',
    'GTM4WP is active too. If it also loads your GTM container, Trackr BD leaves the loading to it, so GTM may come from Google and not wait for consent. Set the container code to Off in GTM4WP to load it from your server URL.': 'GTM4WP-ও চালু আছে। সেটাও আপনার GTM container লোড করলে Trackr BD লোড করার কাজ তার ওপর ছেড়ে দেয়, তাই GTM Google থেকে আসতে পারে এবং consent-এর জন্য অপেক্ষা নাও করতে পারে। আপনার server URL থেকে লোড করতে GTM4WP-তে container code Off করুন।',
    'Could not check whether GTM loads from %1$s: %2$s': '%1$s থেকে GTM লোড হয় কিনা পরীক্ষা করা যায়নি: %2$s',
    'GTM does not load: %1$s answered with HTTP %2$d. In your server container, open the web container client and check that it allows this GTM ID. If it shows a Tag serving path, enter that path here.': 'GTM লোড হচ্ছে না: %1$s থেকে HTTP %2$d এসেছে। আপনার server container-এ web container client খুলে দেখুন এই GTM ID অনুমোদিত কিনা। সেখানে Tag serving path থাকলে সেটা এখানে লিখুন।',
    '%1$s answered, but not with the container %2$s. Check the Tag serving path and the GTM ID.': '%1$s সাড়া দিয়েছে, কিন্তু %2$s container দেয়নি। Tag serving path আর GTM ID মিলিয়ে দেখুন।',
    'Phone number country': 'ফোন নম্বরের দেশ',
    'Automatic': 'স্বয়ংক্রিয়',
    'Adds the country code to phone numbers typed without one. Orders use the country of their address; this is for numbers without an address, such as contact forms. Automatic uses your WooCommerce store country, or Bangladesh without WooCommerce.': 'কান্ট্রি কোড ছাড়া লেখা ফোন নম্বরে কোড যোগ করে। অর্ডারে ঠিকানার দেশ ব্যবহার হয়; এই সেটিং ঠিকানা ছাড়া নম্বরের জন্য, যেমন কন্টাক্ট ফর্ম। স্বয়ংক্রিয় রাখলে আপনার WooCommerce স্টোরের দেশ, আর WooCommerce না থাকলে বাংলাদেশ ধরা হয়।',
    'Event names': 'ইভেন্টের নাম',
    'If your GTM triggers already listen for other names, such as Lead or ViewContent, enter them here. Leave a field empty to keep the name shown. Names are case-sensitive.': 'আপনার GTM ট্রিগার যদি আগে থেকেই অন্য নামে চলে, যেমন Lead বা ViewContent, সেই নাম এখানে লিখুন। ঘর খালি রাখলে দেখানো নামটিই থাকবে। বড় ও ছোট হাতের অক্ষর আলাদা ধরা হয়।',
    'Advanced Data Layer settings': 'Data Layer-এর অ্যাডভান্সড সেটিংস',
    'General': 'সাধারণ',
    'Settings': 'সেটিংস',
    'Data points': 'ডেটা পয়েন্ট',
    'Source': 'সোর্স',
    'Connect with Trackr BD': 'Trackr BD-র সাথে কানেক্ট করুন',
    'Container API key': 'কন্টেইনারের API key',
    'Connect': 'কানেক্ট',
    'Connecting…': 'কানেক্ট হচ্ছে…',
    'Connected to %1$s with the key %2$s.': '%1$s-এর সাথে কানেক্টেড, key %2$s দিয়ে।',
    'Paste the API key from your container page in Trackr BD and press Connect: the server URL below is filled in for you, your tracking subdomain once it is active, otherwise the built-in URL.': 'Trackr BD-তে আপনার কন্টেইনার পেজ থেকে API key পেস্ট করে কানেক্ট চাপুন: নিচের server URL নিজেই বসে যাবে, সাবডোমেইন চালু থাকলে সেটি, না হলে বিল্ট-ইন URL।',
    'Add web GTM script onto every page of your website': 'ওয়েবসাইটের প্রতিটি পেজে ওয়েব GTM স্ক্রিপ্ট যোগ করুন',
    'Select this option if you want to embed the web GTM snippet code onto every page of your website.': 'ওয়েবসাইটের প্রতিটি পেজে ওয়েব GTM স্নিপেট বসাতে চাইলে এটি বেছে নিন।',
    'Update existing web GTM script': 'আগে থেকে থাকা ওয়েব GTM স্ক্রিপ্ট আপডেট করুন',
    'Use this option if you require or have already inserted the web GTM container code manually or through another plugin. In this case the Trackr BD plugin will not add web GTM code onto your website, it will only modify the existing GTM code. This selection becomes available only if the web GTM script has been successfully found on your website.': 'ওয়েব GTM কোড যদি নিজে বা অন্য কোনো প্লাগইন দিয়ে আগেই বসানো থাকে, এটি বেছে নিন। তখন Trackr BD প্লাগইন নতুন GTM কোড যোগ করবে না, শুধু আগের কোডটি বদলে দেবে। ওয়েবসাইটে ওয়েব GTM স্ক্রিপ্ট পাওয়া গেলেই কেবল এই অপশনটি দেখা যায়।',
    'Load GTM with consent': 'সম্মতি পেলে GTM লোড করুন',
    'Select this option if you want GTM not to execute until the visitor consent management platform (CMP) grants ad_storage or analytics_storage consent.': 'ভিজিটরের consent management platform (CMP) ad_storage বা analytics_storage-এর সম্মতি না দেওয়া পর্যন্ত GTM চালু না করতে চাইলে এটি বেছে নিন।',
    'Exclude GTM for user roles': 'কিছু ইউজার রোলের জন্য GTM বাদ দিন',
    'Select this option to prevent GTM from loading for specific logged-in user roles.': 'নির্দিষ্ট রোলের লগ-ইন করা ইউজারদের জন্য GTM লোড বন্ধ রাখতে এটি বেছে নিন।',
    'Disable': 'বন্ধ',
    'Use this option if you do not want to insert web GTM snippet code onto your website.': 'ওয়েবসাইটে ওয়েব GTM স্নিপেট বসাতে না চাইলে এটি বেছে নিন।',
    'Web Google Tag Manager ID: This field is required.': 'ওয়েব Google Tag Manager ID: এই ঘরটি পূরণ করতে হবে।',
    'Web Google Tag Manager ID': 'ওয়েব Google Tag Manager ID',
    'Enter the WEB Google Tag Manager ID, should be formatted as "GTM-XXXXXX".': 'ওয়েব Google Tag Manager ID লিখুন, "GTM-XXXXXX" ফরম্যাটে।',
    'Server URL': 'Server URL',
    'Your Trackr BD server URL: your tracking subdomain once it is active, otherwise the built-in URL. Both are on your container page in Trackr BD. GTM loads from here; leave it empty to load GTM from Google.': 'আপনার Trackr BD server URL: সাবডোমেইন চালু হলে সেটি, না হলে বিল্ট-ইন URL। দুটোই Trackr BD-তে আপনার কন্টেইনার পেজে আছে। GTM এখান থেকে লোড হয়; Google থেকে GTM লোড করতে খালি রাখুন।',
    'Webhooks': 'Webhooks',
    'Send webhooks to server GTM container': 'সার্ভার GTM কন্টেইনারে webhook পাঠান',
    'Sends orders and refunds from your server straight to your server GTM container, so a purchase is tracked even when the browser never fires it. <a href="%s" target="_blank">How to set this up</a>': 'আপনার সার্ভার থেকে অর্ডার আর রিফান্ড সরাসরি সার্ভার GTM কন্টেইনারে পাঠায়, তাই ব্রাউজার ইভেন্ট না পাঠালেও purchase ট্র্যাক হয়। <a href="%s" target="_blank">কীভাবে সেট আপ করবেন</a>',
    'Server GTM container URL': 'সার্ভার GTM কন্টেইনার URL',
    'Leave empty to use the server URL from the General tab. Orders are sent to its /trackr/wp path, where the Trackr Webhook Client in your server container receives them.': 'সাধারণ ট্যাবের server URL ব্যবহার করতে খালি রাখুন। অর্ডারগুলো এর /trackr/wp পাথে যায়, যেখানে আপনার সার্ভার কন্টেইনারের Trackr Webhook Client এগুলো গ্রহণ করে।',
    'Purchase webhook': 'Purchase webhook',
    'Purchase event will be sent whenever a new order is created.': 'নতুন অর্ডার তৈরি হলেই Purchase ইভেন্ট পাঠানো হবে।',
    'When should Meta count a Purchase?': 'Meta কখন Purchase গুনবে?',
    'At checkout': 'চেকআউটের সময়',
    'When the shopper places the order. The browser and the server both send Purchase with the same event ID.': 'ক্রেতা অর্ডার দেওয়ার সময়। ব্রাউজার আর সার্ভার দুটোই একই event ID দিয়ে Purchase পাঠায়।',
    'When the order is confirmed': 'অর্ডার কনফার্ম হলে',
    'Only when you mark the order Processing or Completed, sent from the server once per order. Best for cash on delivery orders you confirm by phone: fake and cancelled orders are never counted. WooCommerce marks cash on delivery orders Processing by itself at checkout; that does not count, so for them Purchase is sent when you mark the order Completed (or Processing again after On hold).': 'শুধু যখন আপনি অর্ডারটি Processing বা Completed করেন, সার্ভার থেকে প্রতি অর্ডারে একবার। ফোনে কনফার্ম করা ক্যাশ অন ডেলিভারি অর্ডারের জন্য সবচেয়ে ভালো: ভুয়া আর বাতিল অর্ডার কখনো গোনা হয় না। WooCommerce চেকআউটের সময় ক্যাশ অন ডেলিভারি অর্ডার নিজেই Processing করে দেয়; সেটি গোনা হয় না, তাই এসব অর্ডারে Purchase যায় যখন আপনি অর্ডারটি Completed করেন (অথবা On hold-এর পরে আবার Processing করেন)।',
    'Refunds are always sent when the Refund webhook is on.': 'Refund webhook চালু থাকলে রিফান্ড সবসময় পাঠানো হয়।',
    'Order paid webhook - processing': 'Order paid webhook - processing',
    'order_paid event will be sent whenever an order is paid (has "Processing" status as per <a href="%s" target="_blank">Woocommerce documentation</a>).': 'অর্ডারের পেমেন্ট হলেই order_paid ইভেন্ট পাঠানো হবে (<a href="%s" target="_blank">WooCommerce ডকুমেন্টেশন</a> অনুযায়ী "Processing" স্ট্যাটাস)।',
    'Order paid webhook - completed': 'Order paid webhook - completed',
    'order_completed event will be sent whenever order status becomes completed (has "Completed" status as per <a href="%s" target="_blank">Woocommerce documentation</a>).': 'অর্ডারের স্ট্যাটাস completed হলেই order_completed ইভেন্ট পাঠানো হবে (<a href="%s" target="_blank">WooCommerce ডকুমেন্টেশন</a> অনুযায়ী "Completed" স্ট্যাটাস)।',
    'Refund webhook': 'Refund webhook',
    'Trackr BD – Server-side Tracking': 'Trackr BD – সার্ভার-সাইড ট্র্যাকিং',
    'Trackr BD': 'Trackr BD',
    'Choose what value goes into each field so it matches the key your ad catalog uses. Defaults match the current behaviour, nothing changes unless you edit a field. These settings apply to both your data layer and webhooks.': 'প্রতিটি ঘরে কোন মান যাবে বেছে নিন, যাতে তা আপনার অ্যাড ক্যাটালগের key-র সাথে মেলে। ডিফল্টগুলো এখনকার আচরণের মতোই; কোনো ঘর না বদলালে কিছুই বদলায় না। এই সেটিংস data layer আর webhook দুটোতেই খাটে।',
    'Reset to defaults': 'ডিফল্টে ফিরিয়ে দিন',
    'Prefix': 'প্রিফিক্স',
    'Custom field key': 'কাস্টম ফিল্ডের key',
    'Remove': 'সরান',
    '+ Add': '+ যোগ করুন',
    'Separator': 'বিভাজক',
    'Result': 'ফলাফল',
    'Paste your container API key first.': 'আগে আপনার কন্টেইনারের API key পেস্ট করুন।',
    'Trackr BD answered with an error (%d). Try again in a minute.': 'Trackr BD একটি এরর দিয়েছে (%d)। এক মিনিট পরে আবার চেষ্টা করুন।',
    'Only administrators can connect the plugin.': 'শুধু অ্যাডমিনিস্ট্রেটররা প্লাগইন কানেক্ট করতে পারেন।',
    'Only administrators can send test webhooks.': 'শুধু অ্যাডমিনিস্ট্রেটররা টেস্ট webhook পাঠাতে পারেন।',
    'Connected to %1$s (%2$s, %3$s). Server URL set to %4$s.': '%1$s-এর সাথে কানেক্টেড (%2$s, %3$s)। Server URL বসানো হয়েছে: %4$s।',
    'The cart item as the GTM Server Side data layer reports it.': 'সার্ভার-সাইড data layer যেভাবে কার্ট আইটেমটি দেখায়।',
    'New to server-side tracking? Follow the': 'সার্ভার-সাইড ট্র্যাকিং-এ নতুন? দেখুন',
    'Trackr BD setup guide': 'Trackr BD সেটআপ গাইড',
    'Activate WooCommerce plugin': 'WooCommerce প্লাগইন চালু করুন',
    'Send test webhook': 'টেস্ট webhook পাঠান',
    'If you have made changes to the settings, first save them before sending the test.': 'সেটিংস বদলে থাকলে টেস্ট পাঠানোর আগে সেভ করুন।',
    'Sending...': 'পাঠানো হচ্ছে...',
    "Couldn't reach Trackr BD: %s": 'Trackr BD-তে পৌঁছানো যায়নি: %s',
    "That API key wasn't accepted. Copy it again from your container page in Trackr BD.": 'এই API key গ্রহণ করা হয়নি। Trackr BD-তে আপনার কন্টেইনার পেজ থেকে আবার কপি করুন।',
}

LIT = r"""(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\$]|\\.)*)")"""
CALL = re.compile(
    r"\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*" + LIT +
    r"\s*,\s*(?:'trackr-bd'|TRACKR_BD_TRANSLATION_DOMAIN)\s*\)", re.S)


def source_strings():
    """msgid -> [file:line], in source order."""
    found = {}
    for dirpath, dirnames, filenames in os.walk(PLUGIN):
        dirnames.sort()
        for name in sorted(filenames):
            if not name.endswith('.php'):
                continue
            path = os.path.join(dirpath, name)
            text = open(path, encoding='utf-8').read()
            for m in CALL.finditer(text):
                raw = m.group(1) if m.group(1) is not None else m.group(2)
                msg = raw.replace("\\'", "'").replace('\\\\', '\\')
                rel = os.path.relpath(path, PLUGIN).replace(os.sep, '/')
                found.setdefault(msg, []).append(f'{rel}:{text.count(chr(10), 0, m.start()) + 1}')
    return found


def po_quote(text):
    return '"' + text.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n') + '"'


def write_po(path, strings, header, translate):
    out = ['msgid ""', 'msgstr ""'] + [po_quote(line + '\n') for line in header] + ['']
    for msg, refs in strings.items():
        out.append('#: ' + ' '.join(refs))
        if re.search(r'%(\d+\$)?[sd]', msg):
            out.append('#, php-format')
        out += ['msgid ' + po_quote(msg), 'msgstr ' + po_quote(translate(msg)), '']
    with open(path, 'w', encoding='utf-8', newline='\n') as f:
        f.write('\n'.join(out))


def write_mo(path, header, entries):
    """GNU .mo, little-endian, entries sorted by msgid as the format requires."""
    pairs = sorted([('', '\n'.join(header) + '\n')] + list(entries.items()), key=lambda p: p[0].encode('utf-8'))
    ids = [p[0].encode('utf-8') for p in pairs]
    strs = [p[1].encode('utf-8') for p in pairs]
    n = len(pairs)
    id_table, str_table = 28, 28 + n * 8
    data_start = 28 + n * 16
    offsets_ids, offsets_strs, data = [], [], b''
    for s in ids:
        offsets_ids.append((len(s), data_start + len(data)))
        data += s + b'\0'
    for s in strs:
        offsets_strs.append((len(s), data_start + len(data)))
        data += s + b'\0'
    out = struct.pack('<7I', 0x950412de, 0, n, id_table, str_table, 0, 0)
    out += b''.join(struct.pack('<2I', *o) for o in offsets_ids)
    out += b''.join(struct.pack('<2I', *o) for o in offsets_strs)
    with open(path, 'wb') as f:
        f.write(out + data)


def main():
    strings = source_strings()
    missing = [s for s in strings if not BN.get(s, '').strip()]
    if missing:
        sys.exit('make-translations: no Bangla for:\n  ' + '\n  '.join(missing))
    bad_digits = [s for s in strings if re.search('[০-৯]', BN[s])]
    if bad_digits:
        sys.exit('make-translations: Bangla digits in:\n  ' + '\n  '.join(bad_digits))
    unused = sorted(set(BN) - set(strings))
    if unused:
        print('make-translations: no longer in the source (dropped):\n  ' + '\n  '.join(unused))

    version = re.search(r'^\s*\*\s*Version:\s*(\S+)', open(os.path.join(PLUGIN, 'trackr-bd.php'), encoding='utf-8').read(), re.M).group(1)
    common = [
        f'Project-Id-Version: Trackr BD {version}',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Domain: trackr-bd',
    ]
    bn_header = common + ['Language: bn_BD', 'Plural-Forms: nplurals=2; plural=(n != 1);']

    os.makedirs(LANGUAGES, exist_ok=True)
    write_po(os.path.join(LANGUAGES, 'trackr-bd.pot'), strings, common, lambda m: '')
    write_po(os.path.join(LANGUAGES, 'trackr-bd-bn_BD.po'), strings, bn_header, lambda m: BN[m])
    write_mo(os.path.join(LANGUAGES, 'trackr-bd-bn_BD.mo'), bn_header, {m: BN[m] for m in strings})
    print(f'make-translations: {len(strings)} strings -> languages/trackr-bd.pot, trackr-bd-bn_BD.po, trackr-bd-bn_BD.mo')


if __name__ == '__main__':
    main()
