Pod::Spec.new do |s|
  s.name = 'SwapilesConnexionWeb'
  s.version = '1.0.0'
  s.summary = "Connexion Google / Facebook avec les sessions de Safari (ASWebAuthenticationSession)."
  s.license = { :type => 'UNLICENSED' }
  s.homepage = 'https://swapiles.com'
  s.author = "Swap'Îles"
  s.source = { :git => 'https://github.com/Emmanueltaochy/swapiles.git', :tag => s.version.to_s }
  s.source_files = 'ios/Plugin/**/*.{swift,h,m}'
  s.ios.deployment_target = '14.0'
  s.dependency 'Capacitor'
  s.swift_version = '5.1'
end
