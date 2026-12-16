// Where a licence is bought: the Memrego website. The address carries the
// installation code and the page here that the website sends the buyer's
// browser back to with the licence (LicenseReturn.vue), so nobody types it.
const BUY_URL = 'https://memrego.eu/buy-licence';

export function buyUrl(installationCode, origin = window.location.origin) {
    return `${BUY_URL}?${new URLSearchParams({ code: installationCode, callback: `${origin}/licence` })}`;
}
