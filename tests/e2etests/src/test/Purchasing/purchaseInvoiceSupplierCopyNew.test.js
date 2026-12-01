// supplier of a purchase invoice: edit menu, edit the original from the copy of a new invoice
// the cases are in purchaseInvoiceSupplier.helpers.js, split into several test files to run in parallel
import {setupSuite, describeEditMenu, describeEditFromCopy, NEW_INVOICE} from './purchaseInvoiceSupplier.helpers.js';

setupSuite();
describeEditMenu();
describeEditFromCopy(NEW_INVOICE);
