// supplier of a purchase invoice: edit the original from the edit menu of a new invoice
// the cases are in purchaseInvoiceSupplier.helpers.js, split into several test files to run in parallel
import {setupSuite, describeEditFromMenu, NEW_INVOICE} from './purchaseInvoiceSupplier.helpers.js';

setupSuite();
describeEditFromMenu(NEW_INVOICE);
