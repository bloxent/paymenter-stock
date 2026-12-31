# Stock for Paymenter

Sold out is not the end: people get in line, and the next free place is kept for the first of them. Products that run on the same machine share what it has. And you say who may order how much. By Bloxent, part of Zrzur.

<!-- cover -->
![Stock for Paymenter: sold out? your place in line is kept](art/cover.png)
<!-- /cover -->

- **A line in front of what is sold out.** One press on the page of the product, and people see their number.
- **The place is really kept.** The first in line gets a message and has some hours, 24 if you change nothing. Nobody else can take it before, not in a second tab and not in the same second. Whoever does not come loses it to the next one.
- **When will one be free?** Services that were cancelled end on a known day. From that the page says when it is probably somebody's turn, and says nothing if nobody can know.
- **Products that share a machine:** 256 GB of memory, one product takes 8, another 24. Each order leaves less for all of them, each end gives it back, and Paymenter's own stock always has the right number.
- **Too much sold?** You see it in red words in the list, with how much is missing.
- **Who may order:** so many at a time, so many ever, only after some days, or only with another product that is running. For products or whole categories, with everything inside them.
- **Only 3 left** stands on the page from the number you choose. It is always the true number.
- **You decide too:** keep a place for one customer at once, or take somebody out of the line.
- Seven languages, and it looks like your theme. With Bloxent Roost it takes every design.

<!-- pictures -->
## In pictures

### A line in front of what is sold out

People get in line, see their number, and when a place will probably be free.

![The page of a product that is sold out, with the place in line](art/page.webp)

### It is your turn

The next free place is kept for the first in line. Nobody else can take it before.

![The first page of a customer with a kept place](art/dashboard.webp)

### Waiting lists

Who waits for what, and since when.

![The waiting lists in the admin area](art/waiting.webp)

### Products that share a machine

Selling one leaves less for the others, by itself.

![The list of shared stock](art/pools.webp)

### Who may order how much

So many at a time, so many ever, only after some days, or only with another product.

![The rules for orders](art/rules.webp)

### In your language

Everything customers see comes in seven languages.

![The place in line in Arabic](art/arabic.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install stock` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentStock`.
2. Turn on **Stock**.
3. Give a product a number under *Stock* on its own page in Paymenter, or let several share one under *Stock, Shared stock*. When it reaches 0, the line opens by itself.

Tried with Paymenter 1.6.3.

## Good to know

- A kept place is taken out of the stock of the product. That is why the number in the admin area is one less for each person it is kept for.
- The clock of Paymenter has to run, as it does for renewals. It gives places on when their time is over.
- A product without a number has no end and no line. A product is in one shared stock at most.
- What a shared stock counts: services that wait for their first payment, that run, and that are paused. Cancelled ones do not take room.
- Rules hold for what customers order themselves. You and your team can order anything for anybody.
- If you turn Stock off, all kept places go back, and the line stays as it was.
- With [Guard](https://github.com/bloxent/paymenter-guard) the line is part of what people can download about themselves, and is deleted with their account.
- How much a machine really has is known by its panel. Here you write the number yourself; [Bridge](https://github.com/bloxent/paymenter-bridge) makes the servers.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
