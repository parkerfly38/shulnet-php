# Purim baskets

Members send shalach manot to each other. The office packs one basket for each recipient, with a card naming every sender
(issue #101).

| File | What it does |
|------|--------------|
| `BasketPeople` | Who can get a basket, and which names members may see |
| `BasketOrders` | Saves and removes a sender's order |
| `Matching` | Works out who each order reaches, including baskets sent in return. Writes nothing |
| `BasketPrice` | What an order costs |
| `CampaignClosing` | Closing, its invoices, late orders and reopening |
| `SenderLists` | Each recipient with all their senders, for printing |
| `BasketPdf`, `VisualText` | Draws the labels and cards; puts Hebrew in drawing order |

Tables: `basket_campaigns`, `basket_orders` (one per sender and campaign), and `basket_gifts` (one per order and recipient).

Screens: `PurimBasketController` (`/admin/purim-baskets`, Fundraising permission) and `Member\PurimBasketController`
(`/member/purim-baskets`).

## Rules

- **Recipients** are current adult members, as in the member directory, less those the office left out of the campaign.
  Someone left out can still send. Each member is a recipient of their own: for a couple who share a basket, leave one out.
- **Privacy:** members can't pick, or see the name of, someone who chose not to be in the directory. "Send to everyone"
  reaches them without naming them. Nobody is told who is sending to them before the campaign is closed.
- **Price:** the campaign's price for each recipient. The price for everyone, if set, is the most any order costs,
  however it was put together. Prices lock at the first order.
- **Nothing is invoiced until the office closes the campaign**, so orders can change freely and each sender gets one
  invoice. Closing works from who is eligible that day. The last day to order stops members, not the office.
- **Returned baskets:** a sender who asked for it sends to everyone who chose them and whom they hadn't chosen. One pass is
  enough, since a returned basket only goes to someone who already sent one.
- **Late orders** (office only, after closing) are invoiced at once and return baskets already sent to that member. Other
  orders don't change, since they are invoiced.
- **Reopening** cancels the invoices and removes returned baskets. It is refused once any payment is made or on its way.
- Saving, closing and reopening lock the campaign's row, so an order can't slip in during closing.
- **Labels and cards** are drawn at exact places on the page rather than from HTML. Lists too long for one piece carry on to
  the next. Lines are broken before `VisualText` reorders them; the other way round would scramble Hebrew.

Tests: `tests/Feature/PurimBasketsTest.php`.
