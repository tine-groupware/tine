
TINE RELEASE NOTES
=====================
                    
  Release:     Jante (2027.11)
  Last change: 2026-09-10

# GENERAL CHANGES (Administrative/Operative)

## Sales: each module has its own switch (Sales.features), the old ones are replaced
The modules of the new documents are on by default, the legacy modules are off. The billing of contracts and the
invoices of the timetracker have their own switches, independent of the modules. The defaults came from
tine20/Sales/config.inc.php before (removed) - set the switches you need in the config of the installation
('Sales' => ['features' => [...]]), switches that are not set keep their default:
- documentOffersModule, documentOrdersModule, documentDeliveriesModule, documentInvoicesModule, documentCreditsModule
  (default true): the modules of the documents with their positions and rights (manage_offers,
  manage_orderconfirmations, manage_invoices, manage_credits - these rights exist now without the legacy modules)
- offersModule + legacyOffers -> legacyOffersModule (default false): the legacy offers ("Angebote (alt)")
- orderConfirmationsModule -> legacyOrderConfirmationsModule (default false): the legacy order confirmations
  ("Aufträge (alt)")
- invoicesModule -> legacyInvoicesModule (default false): the legacy invoices ("Rechnungen (alt)"), and:
  - autoInvoices (default false): cli create_auto_invoices / removeUnbilledAutoInvoices / setLastAutobill /
    transferBillingInformation / updateBillingInformation and "Bill Contract" of the contracts
  - timetrackerInvoices (default false): the invoice of timeaccounts and timesheets, a billed timeaccount gives its
    invoice to its timesheets
