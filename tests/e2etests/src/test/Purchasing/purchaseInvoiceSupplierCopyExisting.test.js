// supplier of a purchase invoice: edit the original from the copy of an existing invoice
// the cases are in purchaseInvoiceSupplier.helpers.js, split into several test files to run in parallel
import {setupSuite, describeEditFromCopy, EXISTING_INVOICE} from './purchaseInvoiceSupplier.helpers.js';

setupSuite();
describeEditFromCopy(EXISTING_INVOICE);
