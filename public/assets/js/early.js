// Loaded in <head> without defer, before the page paints: marks that scripts run, so phone-width
// filter forms can start collapsed behind their "Filters" toggle without first flashing open.
document.documentElement.classList.add('js');
