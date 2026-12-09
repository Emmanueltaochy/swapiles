import Foundation
import Capacitor
import AuthenticationServices

/// Ouvre la page de connexion Google / Facebook dans la fenêtre de connexion
/// d'Apple (ASWebAuthenticationSession). Contrairement au navigateur intégré,
/// elle partage les sessions de Safari : un membre déjà connecté à Google ou
/// Facebook dans Safari n'a qu'à confirmer (« Continuer en tant que … »).
/// Le retour vers l'appli (lien swapiles://connexion?jeton=…) est intercepté
/// par la fenêtre elle-même et renvoyé au JavaScript.
@objc(ConnexionWebPlugin)
public class ConnexionWebPlugin: CAPPlugin, CAPBridgedPlugin, ASWebAuthenticationPresentationContextProviding {
    public let identifier = "ConnexionWebPlugin"
    public let jsName = "ConnexionWeb"
    public let pluginMethods: [CAPPluginMethod] = [
        CAPPluginMethod(name: "ouvrir", returnType: CAPPluginReturnPromise)
    ]

    private var session: ASWebAuthenticationSession?

    @objc func ouvrir(_ call: CAPPluginCall) {
        guard let texte = call.getString("url"), let url = URL(string: texte) else {
            call.reject("Adresse invalide")
            return
        }
        let schema = call.getString("schema") ?? "swapiles"

        DispatchQueue.main.async {
            let session = ASWebAuthenticationSession(url: url, callbackURLScheme: schema) { [weak self] retour, erreur in
                self?.session = nil
                if let retour = retour {
                    call.resolve(["url": retour.absoluteString])
                    return
                }
                if let e = erreur as? ASWebAuthenticationSessionError, e.code == .canceledLogin {
                    call.resolve(["annule": true])
                    return
                }
                call.reject(erreur?.localizedDescription ?? "Connexion interrompue")
            }
            session.presentationContextProvider = self
            // false : on GARDE les sessions de Safari (c'est tout l'intérêt).
            session.prefersEphemeralWebBrowserSession = false
            self.session = session
            if !session.start() {
                self.session = nil
                call.reject("Impossible d'ouvrir la connexion")
            }
        }
    }

    public func presentationAnchor(for session: ASWebAuthenticationSession) -> ASPresentationAnchor {
        return self.bridge?.webView?.window ?? ASPresentationAnchor()
    }
}
