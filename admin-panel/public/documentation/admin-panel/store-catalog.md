# Store Catalog — categories and products

A store sells from its **own categories** and **own products**. This page explains how the pieces connect, and how to manage them from the Store Panel (and from the Admin Panel for any store).

## How categories connect

```
Admin category  ->  (optional) Admin sub-category
      |
      +-->  Store category  ->  Store sub-category      (the store's own names)
                  |
                  +-->  Products
```

- **Admin categories** are the shared catalogue you maintain in **Admin Panel → Catalog → Categories**. They carry tax and commission rates, and decide where a product appears in search and on the home screens.
- A **store category** is the store's own shelf or menu section. It is always **filed under an admin category** (and optionally an admin sub-category). The store chooses its own name.
- A store category can have **sub-categories** of its own (two levels at most). A sub-category stays under the same admin category as its parent.
- For a **restaurant**, every store category is also mapped to a **cuisine**, so guests can filter the menu by cuisine.
- Store categories are shown **only inside that store** (its page and menu filter). They are never home sections, headers or search results of their own.

## Create a category (Store Panel → Categories)

1. Choose the **admin category** (and sub-category if one fits). The tax and commission that apply are shown.
2. Optionally choose **Sits under** one of your categories to make this a sub-category.
3. Give it your **name**, a position and a picture; restaurants also pick the **cuisine**.
4. Save. You can add a sub-category any time with **+ Sub**.

![Store categories](../images/new/store-categories.png)

A category cannot be deleted while it has sub-categories or products.

## Add a product (Store Panel → Products → Add)

The product wizard has five steps: **Category**, **Basics & media**, **Price & options** (food) or **Price, stock & variants** (quick commerce), **SEO**, and **Review & publish**.

![Product wizard](../images/new/store-product-wizard.png)

- Every product must sit in one of the store's own categories. The admin category follows from it; for restaurants the cuisine defaults from the category.
- **Food** shows cuisine, food type (veg / egg / non-veg), preparation time, variants and add-ons. **Quick commerce** shows brand, barcode, unit, stock tracking, replacement policy and attributes.
- New quick-commerce products are **checked by admin** before customers can see them; editing a product never approves it. Restaurant items go live when saved.
- Short on time? Use **Start from the master catalogue** to pick a ready-made product, set a price and finish.

![Products list](../images/new/store-products.png)

## For admins

**Admin Panel → Catalog → Products** lists products across stores with the same wizard, an approval filter and per-service tabs. **Global Categories** is where you create the admin categories the stores file under.

![Admin products](../images/new/admin-product-wizard.png)
