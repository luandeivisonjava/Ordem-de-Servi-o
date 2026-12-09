import { initializeDialogs } from './modules/dialogs';
import { initializeEquipmentForms } from './modules/equipments';
import { initializeServiceOrders } from './modules/service-orders';
import { initializeCatalogPickers } from './modules/catalogs';
import { initializeReports } from './modules/reports';
import logoUrl from '../img/logo.png';
document.querySelectorAll('[data-brand-logo]').forEach((image) => {
    image.src = logoUrl;
});
initializeDialogs();
initializeEquipmentForms();
initializeServiceOrders();
initializeCatalogPickers();
initializeReports();
