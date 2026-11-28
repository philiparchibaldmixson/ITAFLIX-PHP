-- ITAFLIX - conteúdo de demonstração (opcional)
-- Vídeos de exemplo: clipes curtos públicos (Blender Foundation CC-BY, test-videos.co.uk, MDN CC0 e stream HLS de teste da Mux).
-- Substitua por seus próprios vídeos no painel admin.
SET NAMES utf8mb4;

INSERT IGNORE INTO videos (id, kind, title, slug, synopsis, year, duration_min, age_rating, cast_list, director, tags, trailer_url, source_type, source_value, intro_start, intro_end, status, featured, min_plan, views, rating_avg, rating_count) VALUES
(1, 'movie', 'Big Buck Bunny', 'big-buck-bunny', 'Um gigante coelho de bom coração vê sua paz ser destruída por três roedores briguentos. Quando eles passam dos limites, o coelhão decide que é hora da vingança, e ela vem com muito humor e criatividade.', 2008, 10, 'L', 'Coelho Buck, Frank, Rinky, Gimera', 'Sacha Goedegebure', 'demo, animação, humor, família', 'https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'external', 'https://test-videos.co.uk/vids/bigbuckbunny/mp4/h264/720/Big_Buck_Bunny_720_10s_2MB.mp4', NULL, NULL, 'published', 1, 0, 9820, 4.60, 128),
(2, 'movie', 'Sintel', 'sintel', 'Uma jovem guerreira parte em uma jornada perigosa em busca de um pequeno dragão que ela criou como amigo. Entre montanhas geladas e cidades esquecidas, descobre o verdadeiro preço da perda.', 2010, 15, '12', 'Halina Reijn, Thom Hoffman', 'Colin Levy', 'demo, fantasia, dragão, aventura', 'https://www.youtube.com/watch?v=eRsGyueVLvQ', 'external', 'https://test-videos.co.uk/vids/sintel/mp4/h264/360/Sintel_360_10s_1MB.mp4', 3, 6, 'published', 1, 0, 8750, 4.80, 211),
(3, 'movie', 'Tears of Steel', 'tears-of-steel', 'Num futuro devastado, um grupo de guerreiros e cientistas tenta salvar o mundo de uma ameaça robótica gigante, mas o passado deles insiste em voltar para assombrar a missão. (Demonstração de transmissão HLS com troca de qualidade.)', 2012, 12, '12', 'Derek de Lint, Sergio Hasselbaink', 'Ian Hubert', 'demo, ficção científica, robôs, ação', 'https://www.youtube.com/watch?v=R6MlUcmOul8', 'external', 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8', NULL, NULL, 'published', 1, 1, 7410, 4.30, 96),
(4, 'movie', 'Elephants Dream', 'elephants-dream', 'Dois personagens estranhos exploram uma máquina gigantesca e surreal onde nada é o que parece. Um dos primeiros filmes abertos já criados, repleto de imaginação.', 2006, 11, '10', 'Tygo Gernandt, Cas Jansen', 'Bassam Kurdali', 'demo, surreal, animação', 'https://www.youtube.com/watch?v=TLkA0RELQ1g', 'external', 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', NULL, NULL, 'published', 0, 0, 3120, 3.90, 54),
(5, 'movie', 'Chamas Distantes', 'chamas-distantes', 'Quando o fogo cerca a única estrada da cidade, uma equipe improvisada precisa agir rápido. Uma corrida contra o tempo onde cada segundo conta.', 2021, 1, '14', 'Elenco de demonstração', 'Direção ITAFLIX', 'demo, ação, aventura', NULL, 'external', 'https://test-videos.co.uk/vids/jellyfish/mp4/h264/360/Jellyfish_360_10s_1MB.mp4', NULL, NULL, 'published', 0, 1, 5630, 4.10, 61),
(6, 'movie', 'Fuga Total', 'fuga-total', 'Ninguém escapa da Ilha Vermelha, até agora. Um prisioneiro tem poucos segundos para atravessar o ponto sem retorno em um suspense de tirar o fôlego.', 2020, 1, '16', 'Elenco de demonstração', 'Direção ITAFLIX', 'demo, suspense, ação', NULL, 'external', 'https://test-videos.co.uk/vids/bigbuckbunny/mp4/h264/360/Big_Buck_Bunny_360_10s_1MB.mp4', NULL, NULL, 'published', 0, 2, 4410, 4.00, 47),
(7, 'movie', 'Dias de Alegria', 'dias-de-alegria', 'Uma comédia leve sobre amigos que transformam qualquer tarde comum numa festa inesquecível. Perfeito para assistir em família.', 2023, 1, 'L', 'Elenco de demonstração', 'Direção ITAFLIX', 'demo, comédia, família', NULL, 'external', 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', NULL, NULL, 'published', 0, 0, 2980, 4.20, 39),
(8, 'movie', 'Passeio Radical', 'passeio-radical', 'Estrada, velocidade e muita adrenalina. Três amigos fazem um passeio que vai muito além do esperado.', 2022, 1, '10', 'Elenco de demonstração', 'Direção ITAFLIX', 'demo, aventura, estrada', NULL, 'external', 'https://test-videos.co.uk/vids/sintel/mp4/h264/360/Sintel_360_10s_1MB.mp4', NULL, NULL, 'published', 0, 0, 3560, 3.80, 33),
(9, 'series', 'Contos do Coelho', 'contos-do-coelho', 'Uma série animada que reúne histórias fantásticas: do coelho gigante aos sonhos de elefante, passando por jornadas épicas. Mundos diferentes, uma só imaginação.', 2024, NULL, 'L', 'Elenco de demonstração', 'Estúdio ITAFLIX', 'demo, animação, série, família', NULL, 'external', NULL, NULL, NULL, 'published', 1, 0, 6340, 4.70, 77),
(10, 'series', 'Colapso', 'colapso', 'Quando a cidade entra em colapso, um grupo de desconhecidos precisa confiar uns nos outros para sobreviver. Suspense e drama em cada episódio.', 2023, NULL, '14', 'Elenco de demonstração', 'Estúdio ITAFLIX', 'demo, suspense, drama, série', NULL, 'external', NULL, NULL, NULL, 'published', 0, 1, 5120, 4.40, 58),
(11, 'movie', 'Na Estrada com os Gigantes', 'na-estrada-com-os-gigantes', 'Documentário que acompanha uma caravana de aventureiros por mil quilômetros de estrada, mostrando bastidores, desafios e a paixão por quatro rodas.', 2019, 1, 'L', 'Elenco de demonstração', 'Direção ITAFLIX', 'demo, documentário, estrada', NULL, 'external', 'https://test-videos.co.uk/vids/jellyfish/mp4/h264/720/Jellyfish_720_10s_2MB.mp4', NULL, NULL, 'published', 0, 0, 1890, 3.70, 22),
(12, 'movie', 'Quanto Vale um Sonho', 'quanto-vale-um-sonho', 'Com apenas mil reais no bolso, o que dá para comprar? Um documentário curioso e bem-humorado sobre escolhas, valor e criatividade.', 2018, 1, 'L', 'Elenco de demonstração', 'Direção ITAFLIX', 'demo, documentário, humor', NULL, 'external', 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', NULL, NULL, 'published', 0, 0, 1540, 3.60, 18);

INSERT IGNORE INTO video_categories (video_id, category_id) VALUES
(1, 3), (1, 9), (1, 4),
(2, 3), (2, 12), (2, 2),
(3, 6), (3, 1),
(4, 3), (4, 12), (4, 6),
(5, 1), (5, 2),
(6, 11), (6, 1),
(7, 4), (7, 9),
(8, 2), (8, 4),
(9, 3), (9, 9), (9, 12),
(10, 11), (10, 5),
(11, 8), (11, 2),
(12, 8), (12, 4);

INSERT IGNORE INTO seasons (id, video_id, number, title, sort_order) VALUES
(1, 9, 1, 'Temporada 1', 1),
(2, 10, 1, 'Temporada 1', 1),
(3, 10, 2, 'Temporada 2', 2);

INSERT IGNORE INTO episodes (id, season_id, video_id, number, title, synopsis, duration_min, source_type, source_value, sort_order) VALUES
(1, 1, 9, 1, 'O Despertar', 'O coelho gigante acorda e descobre que seu vale já não é o mesmo.', 10, 'external', 'https://test-videos.co.uk/vids/bigbuckbunny/mp4/h264/360/Big_Buck_Bunny_360_10s_1MB.mp4', 1),
(2, 1, 9, 2, 'Sonhos de Elefante', 'Em uma máquina gigante, dois viajantes encontram segredos surpreendentes.', 11, 'external', 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 2),
(3, 1, 9, 3, 'A Busca', 'Uma guerreira cruza o mundo atrás de um velho amigo.', 15, 'external', 'https://test-videos.co.uk/vids/sintel/mp4/h264/360/Sintel_360_10s_1MB.mp4', 3),
(4, 2, 10, 1, 'Primeiro Abalo', 'A cidade treme e ninguém sabe por quê.', 1, 'external', 'https://test-videos.co.uk/vids/jellyfish/mp4/h264/360/Jellyfish_360_10s_1MB.mp4', 1),
(5, 2, 10, 2, 'Rota de Fuga', 'Os sobreviventes precisam escolher: ficar ou fugir.', 1, 'external', 'https://test-videos.co.uk/vids/bigbuckbunny/mp4/h264/360/Big_Buck_Bunny_360_10s_1MB.mp4', 2),
(6, 3, 10, 1, 'Cinzas', 'Meses depois, os rastros do colapso ainda estão por toda parte.', 1, 'external', 'https://test-videos.co.uk/vids/sintel/mp4/h264/360/Sintel_360_10s_1MB.mp4', 1);

INSERT IGNORE INTO banners (id, title, subtitle, video_id, sort_order, active) VALUES
(1, 'Sintel', 'Uma jornada épica atrás de um pequeno dragão.', 2, 1, 1),
(2, 'Contos do Coelho', 'A nova série animada para toda a família.', 9, 2, 1),
(3, 'Tears of Steel', 'O futuro da humanidade está em jogo.', 3, 3, 1);
