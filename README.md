# Identity for Paymenter

Know who orders in your shop: papers, age, address or company, checked by you or by Stripe, and deleted afterwards. And let people sign in with the account of their company. Part of Bloxent, by Zrzur.

<!-- cover -->
![Identity for Paymenter: know who orders, and keep no papers](art/cover.png)
<!-- /cover -->

## Checks

- **Ready to start with**: an identity document, proof of age, proof of address, and a company. Change them, or build your own from pictures, files, a day of birth, text and things to agree to.
- **You choose whom you ask**: everybody, only people without a running service, some products, some countries, from a sum on, or one person by hand.
- **Before ordering, or before the server starts.** In the second way people pay first. Their server starts by itself the moment everything is accepted.
- **Accept, ask once more, or do not accept.** The account, the answers and the papers stand beside each other, and the customer gets a letter each time.
- **Again after a time**, for example every year, with a letter two weeks before.
- **Stripe Identity** can do the looking, when you put in a key. It compares the document with the face. The pictures never reach your shop, and they are deleted at Stripe afterwards.

## Papers do not stay

- They are locked with the key of your shop as soon as they arrive, outside of what the web server shows.
- They are **deleted the moment somebody decides**, together with the answers. What stays is the result, who decided, and what you chose to keep, like a number in a register. Of a birthday only "18 or older" stays.
- Nobody decides? After 30 days they go anyway.
- Place and device are taken out of photos.
- Every look of your team is written down, and the name of the one who looks stands across the picture.

## Easy for your customers

- They see what is needed, why, and how far it is, in English, Arabic, German, French, Spanish, Russian and Chinese.
- **Go on by phone**: a code to scan, pictures with the phone, and the computer goes on by itself. Nobody has to sign in there.
- Pictures are made smaller in the browser, so sending them is quick.

## Company sign-in

- **OpenID Connect** for Microsoft Entra, Google, Keycloak, authentik, Okta, Auth0, Zitadel and others. A button in the sign-in page, a test in the admin area.
- **Groups give roles.** Who is in "support" there gets the role for it here, and loses it with the group. Roles given by hand are never touched.
- **Only this way**, if a company wants it: people with its mail domain cannot come in with a password any more.
- **Accounts that are here already** are joined only when the provider has checked the address. For your own team its domain has to be named as well.
- The second step of the shop stays, unless you say that the provider asks for one.

<!-- pictures -->
## In pictures

### Everything beside each other

What the account says, what they wrote, and the papers. Three buttons, and the papers are gone.

![Papers of a customer beside the account](art/decide.webp)

### Easy for your customers

They see what is needed and why. Pictures are made smaller in the browser, and go on by phone with a code.

![The page of a customer with what is asked for](art/mine.webp)

### Who was checked, and by whom

Only the result is kept: accepted, until when, and what you wanted to keep.

![The list of checked people](art/people.webp)

### You choose whom you ask

Everybody, new people only, some products, some countries, or from a sum on. Before ordering, or before the server starts.

![The rules of what is asked for](art/checks.webp)

### Paid, but not started yet

The server starts by itself as soon as everything is fine.

![Services that wait for papers](art/paid.webp)

### Sign in with the account of a company

Entra, Google, Keycloak, authentik, Okta and everything else that speaks OpenID Connect.

![The list of company sign-ins](art/doors.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install identity` on the command line. By hand:
<!-- /way -->

1. Put the folder `BloxentIdentity` into `extensions/Others` of your Paymenter.
2. Admin area, **Extensions**, install **Identity**. Nothing is asked of anybody yet.
3. **Identity** in the menu, **What is asked for**, and take what fits.

For a company: **Company sign-in**, **Add one**. Afterwards give the provider the redirect address you see there, and press **Try it**. If the only way in ever breaks, `php artisan bxidentity:open` lets everybody in with a password again.

The four rights of a role: see who was checked, look at papers and decide, change what is asked for, set up companies. Only somebody who may do everything can join groups with roles.

## Good to know

- Ask only for what you need, and say why. In many countries you must have a reason to ask for a document, and may not keep a copy. Ask somebody who knows the law where you are.
- Services that run already go on, also when you ask for something new.
- When you do not accept somebody who has paid, cancel the service and give the money back yourself.
- Before every order, also with the same customer, the rules are read anew. Orders your team makes are not stopped.

## Tried, and not tried

Tried in Paymenter 1.6.3 with 185 checks, and 15 more in a real Chrome: papers from a computer and from a phone, every way of deciding, servers that wait and start, forged and old answers of a provider, and who may see what. The company sign-in was tried with a small provider of our own.

Not tried: a real account at Entra, Google, Keycloak, authentik or the others, and a real check by Stripe. Both are built after their documents. If something does not fit, open an issue here, without names and without papers.

## Tests

`tests/run.sh <container>` runs them in a local Paymenter in Docker. Never on a shop with customers.

Bloxent by Zrzur. See `LICENSE`.
