// supplier of a purchase invoice: edit the original from the edit menu of an existing invoice
// the cases are in purchaseInvoiceSupplier.helpers.js, split into several test files to run in parallel
import {setupSuite, describeEditFromMenu, EXISTING_INVOICE} from './purchaseInvoiceSupplier.helpers.js';

setupSuite();
describeEditFromMenu(EXISTING_INVOICE);
