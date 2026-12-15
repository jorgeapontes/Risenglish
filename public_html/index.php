<?php require 'p/includes/conexao.php'; require 'p/includes/site_settings.php'; ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aulas de Inglês Online com Foco em Conversação | Risenglish</title>
    <meta name="description" content="Aprenda a falar inglês com confiança em aulas online com a professora Laura Antero. Método focado em conversação e escuta ativa, com acompanhamento individual.">
    <link rel="canonical" href="https://risenglish.com.br/">

    <!-- Open Graph / redes sociais (prévia no WhatsApp, Instagram, Facebook) -->
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:site_name" content="Risenglish">
    <meta property="og:url" content="https://risenglish.com.br/">
    <meta property="og:title" content="Aulas de Inglês Online com Foco em Conversação | Risenglish">
    <meta property="og:description" content="Fale inglês com confiança. Método focado em conversação e escuta ativa, com acompanhamento individual da professora Laura Antero.">
    <meta property="og:image" content="https://risenglish.com.br/LogoRisenglish.png">
    <meta name="twitter:card" content="summary">

    <!-- Dados estruturados (Schema.org) -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "EducationalOrganization",
        "name": "Risenglish",
        "url": "https://risenglish.com.br/",
        "logo": "https://risenglish.com.br/LogoRisenglish.png",
        "description": "Aulas de inglês online com foco em conversação e escuta ativa, com acompanhamento individual.",
        "founder": {
            "@type": "Person",
            "name": "Laura Antero",
            "jobTitle": "Professora de inglês"
        },
        "sameAs": [
            "https://www.instagram.com/miss.antero/"
        ],
        "contactPoint": {
            "@type": "ContactPoint",
            "telephone": "+55-41-9716-2705",
            "contactType": "customer service",
            "availableLanguage": ["Portuguese", "English"]
        },
        "areaServed": "BR",
        "inLanguage": "pt-BR"
    }
    </script>

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <!-- ?v= muda a cada alteração do arquivo, para o navegador não usar o CSS antigo do cache (1 mês) -->
    <link rel="stylesheet" href="css/index.css?v=<?php echo filemtime(__DIR__ . '/css/index.css'); ?>">
    <link rel="shortcut icon" href="<?php echo htmlspecialchars(get_setting('logo_image','LogoRisenglish.png')); ?>" type="image/x-icon">
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <h3>RISENGLISH</h3>
            </div>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="#home" class="nav-link">Início</a>
                </li>
                <li class="nav-item">
                    <a href="#methodology" class="nav-link">Metodologia</a>
                </li>
                <li class="nav-item">
                    <a href="#about" class="nav-link">Sobre</a>
                </li>
                <li class="nav-item">
                    <a href="#contact" class="nav-link">Contato</a>
                </li>
                <li class="nav-item">
                    <a href="p/login" class="nav-link login-btn">Login</a>
                </li>
            </ul>
            <div class="hamburger">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero">
        <div class="hero-background">
            <div class="hero-shape hero-shape-1"></div>
            <div class="hero-shape hero-shape-2"></div>
            <div class="hero-shape hero-shape-3"></div>
        </div>
        <div class="hero-container">
            <div class="hero-content">
                <h1 class="hero-title">
                    <span class="title-line"><?php echo htmlspecialchars(get_setting('hero_title_line1','Fale inglês com confiança.')); ?></span>
                    <span class="title-line accent"><?php echo htmlspecialchars(get_setting('hero_title_line2','Cresça com propósito.')); ?></span>
                </h1>
                <p class="hero-subtitle"><?php echo nl2br(htmlspecialchars(get_setting('hero_subtitle','Desbloqueie seu potencial com uma metodologia focada em conversação e escuta ativa! Não é só sobre aprender inglês. É sobre transformar sua comunicação e seu futuro.'))); ?></p>
                <div class="hero-buttons">
                    <a href="<?php echo htmlspecialchars(get_setting('hero_button1_link','#methodology')); ?>" class="btn btn-primary">
                        <span><?php echo htmlspecialchars(get_setting('hero_button1_text','Conheça o Método')); ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </a>
                    <a href="<?php echo htmlspecialchars(get_setting('hero_button2_link','#contact')); ?>" class="btn btn-secondary">
                        <span><?php echo htmlspecialchars(get_setting('hero_button2_text','Quero me Inscrever!')); ?></span>
                    </a>
                </div>
                <div class="hero-features">
                    <div class="feature-item">
                        <i class="fas fa-check-circle"></i>
                        <span>Aulas Online</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-check-circle"></i>
                        <span>Resultados Reais</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-check-circle"></i>
                        <span>Suporte Individual</span>
                    </div>
                </div>
            </div>
            <div class="hero-image">
                <div class="logo-orbit">
                    <img src="<?php echo htmlspecialchars(get_setting('hero_image','LogoRisenglish.png')); ?>" alt="Logo Risenglish">
                    <span class="orbit-ring" aria-hidden="true"></span>
                    <span class="orbit-semicircle" aria-hidden="true"></span>
                </div>
            </div>
        </div>
        <div class="scroll-indicator">
            <div class="scroll-arrow" aria-hidden="true">
                <span class="arrow"></span>
            </div>
        </div>
    </section>

    <!-- Methodology Section -->
    <section id="methodology" class="methodology">
        <div class="container">
            <!-- Cabeçalho: Título + Texto + Imagem -->
            <div class="methodology-header">
                <div class="methodology-content">
                    <h2 class="section-title"><?php echo htmlspecialchars(get_setting('methodology_title','Nossa Metodologia')); ?></h2>
                    <p class="methodology-text"><?php echo nl2br(htmlspecialchars(get_setting('methodology_text1','Você nasceu biologicamente programado para aprender idiomas. Seu cérebro aprende línguas <strong>através de uso real</strong>, não decorando regras isoladas ou listas intermináveis de palavras.'))); ?></p>
                    <p class="methodology-text"><?php echo nl2br(htmlspecialchars(get_setting('methodology_text2','É porque o cérebro <strong>não aprende idioma por memorização</strong>, mas sim por um processo natural baseado em <strong>exposição, prática e ajuste contínuo</strong>.'))); ?></p>
                </div>
                <div class="methodology-image">
                    <div class="image-frame">
                        <img src="<?php echo htmlspecialchars(get_setting('methodology_image','Metodologia.png')); ?>" alt="Metodologia Risenglish">
                    </div>
                </div>
            </div>

            <!-- Cards: Aquisição, Prática e Ajuste -->
            <div class="methodology-cards">
                <div class="methodology-card">
                    <div class="card-icon">
                        <i class="fas fa-brain"></i>
                    </div>
                    <h3 class="card-title">AQUISIÇÃO</h3>
                    <div class="card-content">
                        <p>Entrada de conteúdo real: listening, leitura simples, vocabulário em uso</p>
                    </div>
                </div>
                <div class="methodology-card">
                    <div class="card-icon">
                        <i class="fas fa-comments"></i>
                    </div>
                    <h3 class="card-title">PRÁTICA</h3>
                    <div class="card-content">
                        <p>Ativação: conversação guiada, repetição inteligente, tarefas reais</p>
                    </div>
                </div>
                <div class="methodology-card">
                    <div class="card-icon">
                        <i class="fas fa-sync-alt"></i>
                    </div>
                    <h3 class="card-title">AJUSTE</h3>
                    <div class="card-content">
                        <p>Feedback individual, correções naturais, evolução contínua</p>
                    </div>
                </div>
            </div>

            <!-- Card de Benefícios -->
            <div class="methodology-benefits">
                <h3>Porque esse método funciona:</h3>
                <ul>
                    <li><i class="fas fa-check"></i> Baseado em como o cérebro realmente aprende</li>
                    <li><i class="fas fa-check"></i> Aplicado ao mundo real, não à teoria vazia</li>
                    <li><i class="fas fa-check"></i> Foco na comunicação, não em regras</li>
                    <li><i class="fas fa-check"></i> Evolução contínua e personalizada</li>
                    <li><i class="fas fa-check"></i> Microvitórias diárias que constroem fluência duradoura</li>
                    <li><i class="fas fa-check"></i> Desenvolvimento emocional e confiança comunicativa</li>
                </ul>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="about">
        <div class="container">
            <div class="about-container">
                <div class="about-image">
                    <div class="image-frame">
                        <img src="<?php echo htmlspecialchars(get_setting('about_image','p/professora.jpg')); ?>" alt="Professora Laura Antero, da Risenglish">
                        <div class="image-overlay">
                            <div class="experience-badge">
                                <span>+ de 500 alunos</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="about-content">
                    <h2 class="section-title">Sobre Mim</h2>
                    <p class="about-text"><?php echo nl2br(htmlspecialchars(get_setting('about_text','Sou Laura Antero, natural de Ponta Grossa (PR) e atualmente em Jundiaí (SP). Construí minha trajetória lecionando em escolas e descobri, nas aulas particulares, a melhor forma de acompanhar de perto e celebrar cada pequeno progresso dos meus alunos. Sou formada em Letras – Português/Inglês e Literaturas pela UEPG, com láurea acadêmica, e possuo certificação internacional pela ACE English Malta, onde também fiz intercâmbio. Na Rise English, transformo essa experiência em propósito: ajudar alunos a evoluírem com confiança, fluência e propósito, em um ambiente acolhedor e humano. Acredito que aprender é um processo de evolução contínua, e é esse crescimento, em cada história, que me inspira a seguir ensinando com entusiasmo e dedicação todos os dias.'))); ?></p>
                </div>
            </div>
        </div>
        <center>
        <div class="about-features">
            <div class="feature">
                <i class="fa-solid fa-comments"></i>
                <div class="feature-text">
                    <h4>Metodologia Conversacional</h4>
                    <p>Aprenda com foco em speaking e listening, tudo sobre conexão real.</p>
                </div>
            </div>
            <div class="feature">
                <i class="fa-solid fa-mug-hot"></i>
                <div class="feature-text">
                    <h4>Acompanhamento Individual</h4>
                    <p>Você evolui no seu ritmo, com suporte direto da professora.</p>
                </div>
            </div>
            <div class="feature">
                <i class="fa-solid fa-star"></i>
                <div class="feature-text">
                    <h4>Exclusividade Risenglish</h4>
                    <p>Conteúdos autorais e práticos, pensados para cada nível e objetivo.</p>
                </div>
            </div>
        </div>
        </center>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="contact">
        <div class="container">
            <div class="contact-container">
                <h2 class="section-title">Vamos Conversar?</h2>
                <p class="contact-subtitle">Entre em contato e comece sua jornada no inglês hoje mesmo:</p>
                <div class="contact-buttons">
                    <a href="<?php echo htmlspecialchars(get_setting('contact_form_link','https://docs.google.com/forms/d/e/1FAIpQLSdEDqEX0jYnXMELzBEpa1H-QYoOAyxAFCc_xsPAXOK_PzTPeg/viewform')); ?>" class="contact-btn forms" target="_blank">
                        <i class="fa-brands fa-wpforms"></i>
                        <div class="btn-text">
                            <span>Formulário</span>
                            <small>Inscrição online</small>
                        </div>
                    </a>
                    <a href="<?php echo htmlspecialchars(get_setting('contact_whatsapp_link','https://wa.me/554197162705?text=Olá! Gostaria de mais informações sobre as aulas')); ?>" class="contact-btn whatsapp" target="_blank">
                        <i class="fab fa-whatsapp"></i>
                        <div class="btn-text">
                            <span>WhatsApp</span>
                            <small>Resposta rápida</small>
                        </div>
                    </a>
                    <a href="<?php echo htmlspecialchars(get_setting('contact_instagram','https://www.instagram.com/miss.antero/')); ?>" class="contact-btn instagram" target="_blank">
                        <i class="fab fa-instagram"></i>
                        <div class="btn-text">
                            <span>Instagram</span>
                            <small>@miss.antero</small>
                        </div>
                    </a>
                </div>
            </div>
            <div class="backtop">
                <a href="#home" class="btn btn-backtop">
                    <span>Voltar ao topo</span>
                </a>
            </div>
        </div>
        
        <!-- Footer -->
        <footer class="footer">
            <div class="footer-content">
                <div class="footer-brand">
                    <h3 class="footer-logo">RISENGLISH</h3>
                    <p class="footer-tagline"><?php echo htmlspecialchars(get_setting('footer_tagline','Transformando vidas através do inglês com metodologia natural e humana.')); ?></p>
                    <div class="social-links">
                        <a href="https://www.instagram.com/miss.antero/" class="social-link" target="_blank">
                            <i class="fab fa-instagram"></i>
                        </a>
                        <a href="https://wa.me/554197162705?text=Olá! Gostaria de mais informações sobre as aulas" class="social-link" target="_blank">
                            <i class="fab fa-whatsapp"></i>
                        </a>
                        <a href="mailto:contato@risenglish.com" class="social-link">
                            <i class="fas fa-envelope"></i>
                        </a>
                    </div>
                </div>
                
                <div class="footer-links">
                    <div class="footer-column">
                        <h4>Navegação</h4>
                        <ul>
                            <li><a href="#home">Início</a></li>
                            <li><a href="#methodology">Metodologia</a></li>
                            <li><a href="#about">Sobre Mim</a></li>
                            <li><a href="#contact">Contato</a></li>
                        </ul>
                    </div>
                    
                    <div class="footer-column">
                        <h4>Metodologia</h4>
                        <ul>
                            <li><a href="#methodology">Aquisição</a></li>
                            <li><a href="#methodology">Prática</a></li>
                            <li><a href="#methodology">Ajuste</a></li>
                            <li><a href="#methodology">Benefícios</a></li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="footer-bottom">
                <div class="footer-copyright">
                    <p>&copy; Risenglish by Laura Antero. Todos os direitos reservados.</p>
                </div>
                <div class="footer-credits">
                    <a href="politica_privacidade">Política de Privacidade </a>
                    <a> / </a>
                    <a href="termos_de_uso">Termos de Uso</a>
                </div>
            </div>
        </footer>
    </section>

    <script>
        // Menu Mobile
        const hamburger = document.querySelector('.hamburger');
        const navMenu = document.querySelector('.nav-menu');

        hamburger.addEventListener('click', () => {
            hamburger.classList.toggle('active');
            navMenu.classList.toggle('active');
        });

        document.querySelectorAll('.nav-link').forEach(link =>
            link.addEventListener('click', () => {
                hamburger.classList.remove('active');
                navMenu.classList.remove('active');
            })
        );

        // Scroll suave com easing personalizado
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                const target = document.querySelector(targetId);
                if (!target) return;

                const navbarHeight = document.querySelector('.navbar').offsetHeight;
                const targetPos = target.getBoundingClientRect().top + window.scrollY - navbarHeight;
                const startPos = window.scrollY;
                const distance = targetPos - startPos;
                const duration = 1000;
                let start = null;

                function easeInOutCubic(t, b, c, d) {
                    t /= d / 2;
                    if (t < 1) return c / 2 * t * t * t + b;
                    t -= 2;
                    return c / 2 * (t * t * t + 2) + b;
                }

                function animation(currentTime) {
                    if (start === null) start = currentTime;
                    const timeElapsed = currentTime - start;
                    const run = easeInOutCubic(timeElapsed, startPos, distance, duration);
                    window.scrollTo(0, run);
                    if (timeElapsed < duration) requestAnimationFrame(animation);
                }

                requestAnimationFrame(animation);
            });
        });

        // Navbar dinâmica ao rolar
        window.addEventListener('scroll', () => {
            const navbar = document.querySelector('.navbar');
            if (window.scrollY > 100) {
                navbar.style.background = 'rgba(10,25,49,0.98)';
                navbar.style.padding = '0.8rem 0';
                navbar.style.boxShadow = '0 2px 20px rgba(0,0,0,0.1)';
            } else {
                navbar.style.background = 'rgba(10,25,49,0.95)';
                navbar.style.padding = '1rem 0';
                navbar.style.boxShadow = 'none';
            }
            updateActiveNavLink();
        });

        // Atualiza link ativo conforme scroll
        function updateActiveNavLink() {
            const sections = document.querySelectorAll('section');
            const navLinks = document.querySelectorAll('.nav-link');
            const scrollY = window.scrollY + document.querySelector('.navbar').offsetHeight + 100;
            let current = '';

            sections.forEach(section => {
                if (scrollY >= section.offsetTop && scrollY < section.offsetTop + section.offsetHeight)
                    current = section.getAttribute('id');
            });

            navLinks.forEach(link => {
                link.classList.toggle('active', link.getAttribute('href') === `#${current}`);
            });
        }

        // Animações de entrada
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.isIntersecting) entry.target.classList.add('visible');
            });
        }, { threshold: 0.15 });

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.fade-in, .slide-in-left, .slide-in-right')
                .forEach(el => observer.observe(el));
        });

        updateActiveNavLink();
    </script>
</body>
</html>