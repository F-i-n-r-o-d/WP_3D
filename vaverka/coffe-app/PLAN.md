# Coffee Shop App Project Plan

## Working instructions for agents

- Before starting work, read this project's `AGENTS.md` and follow its rules, then inspect the existing code and conventions relevant to your task.
- Work only inside the coffee app project directory.
- Keep each implementation task focused on one project part from the plan below.
- If a task depends on a part that does not exist yet, create only the smallest useful skeleton needed to make progress and mark unfinished work with clear `TODO` comments or documentation. Do not invent full behavior for the missing part; describe what it must provide and continue with independent work where possible.
- Do not add dependencies without approval. Follow the existing Laravel project structure and conventions.
- For each behavior you implement, add or update appropriate automated tests and run the relevant tests before considering the work complete. Fix failures caused by your changes; report any unrelated or environment-related failures.
- Commit changes that are complete, work as intended, and have passed their relevant checks. Keep each commit focused on a project part, and do not commit unfinished or failing work.

## Implementation plan

1. **Order data model and lifecycle** — Define how coffee orders and their items are stored, validate order data, and support the statuses `Waiting`, `Preparing`, `Out for delivery`, and `Completed`. Keep status changes within this lifecycle.
2. **Customer order placement** — Build the customer-facing flow for selecting products from the catalog and submitting an order, with clear validation and confirmation.
3. **Customer order status page** — Let customers see the current status of the orders they created, without exposing other customers' orders.
4. **Barista authentication** — Protect the barista area with a password-protected sign-in and restrict its pages and actions to authenticated barista users.
5. **Customer accounts and cubicle numbers** — Let customers create an account with a cubicle number, associate their orders with their account, and use that identity to access their order status.
6. **Barista product catalog management** — Let authorized baristas add, edit, and remove products customers can order.
7. **Barista order overview and filters** — Show all orders to authorized baristas and provide useful filters, such as order status.
8. **Barista status management** — Let authorized baristas update order status and show the updated state to customers.
9. **Versioned order API** — Provide documented API endpoints for creating orders and retrieving their status so alternative frontends can use the app. Apply the same validation, privacy, and status rules as the web interface.
10. **Responsive visual design** — Create a polished, consistent interface for the customer and barista areas that works on common screen sizes and is usable with keyboard navigation.

## Completion checks

- Customers can place an order and view only the status of orders they created.
- Barista pages and status-changing actions require authentication; authorized baristas can view, filter, and update orders.
- The API supports alternative frontends without bypassing the app's validation or access rules.
- The interface is visually polished and works on common screen sizes.
