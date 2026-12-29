const BasePage = require ('./BasePage');
const {Key, By, until} = require('selenium-webdriver');

class WpLogin extends BasePage {

    inputUser = 'user_login';
    inputPass = 'user_pass';

    /**
     * As WP Cookies are 'httpOnly' and 'secure'
     * we need to perform logout on server side,
     * as driver.deleteAllCookies() does not work.
     *
     * Reads the logout URL from the (hidden) admin bar link instead of hovering the
     * menu open: other admin bar items, such as "Database: SQLite", shift the menu
     * away from where a hover lands.
     *
     * @returns {Promise<void>}
     */
    async doLogout(){
        const isLoggedIn = await this.isLoggedIn();
        if (!isLoggedIn) {
            return;
        }
        const logoutLink = await this.driver.findElement(By.css('#wp-admin-bar-logout a'));
        const logoutUrl = await logoutLink.getAttribute('href');
        await this.go_to_url(logoutUrl);
    }

    async doLogin(auth){
        const isLoggedIn = await this.isLoggedIn();
        if (isLoggedIn) {
            return;
        }
        if (!auth) {
            auth = this.settings.wpLogin.admin;
        }
        // Wait a little
        await new Promise(resolve => setTimeout(resolve, 500));

        const userInput = By.id(this.inputUser);
        const passInput = By.id(this.inputPass);

        const userInputElement = await this.driver.findElement(userInput);
        await this.driver.wait(until.elementIsVisible(userInputElement));
        const passInputElement = await this.driver.findElement(userInput);
        await this.driver.wait(until.elementIsVisible(passInputElement));

        await this.enterText(userInput, auth.user);
        await this.enterText(passInput, auth.pass);
        await this.enterText(passInput, Key.RETURN);

        const revealed = await this.driver.findElement(By.css("body.wp-admin"), 6000);
        return this.driver.wait(until.elementIsVisible(revealed));
    }

    async isLoggedIn(){
        // Frontend: body.logged-in
        // Backend: body.wp-admin
        return this.driver.executeScript("return Array.prototype.includes.call(document.getElementsByTagName('body')[0].classList, 'logged-in')||Array.prototype.includes.call(document.getElementsByTagName('body')[0].classList, 'wp-admin')");
    }
}
module.exports = WpLogin;
