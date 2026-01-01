# ElasticPress P2P Integration

A WordPress plugin that integrates [ElasticPress](https://github.com/10up/ElasticPress) with [Posts to Posts](https://github.com/scribu/wp-posts-to-posts) to enable Elasticsearch-powered queries for post relationships.

## Description

This plugin integrates ElasticPress with Posts to Posts to enable Elasticsearch queries for post relationships. It does three things:

- **Updates Elasticsearch mapping** to support P2P connections by adding dynamic templates and properties to the index mapping
- **Indexes P2P connections** for each post in Elasticsearch, storing connection metadata (p2p_id, p2p_from, p2p_to) alongside post data
- **Converts P2P query variables** to Elasticsearch filters so you can query connected posts through ES

The plugin automatically reindexes affected posts when P2P connections are created or deleted.

## Requirements

- WordPress 6.2 or higher
- PHP 7.4 or higher
- [ElasticPress](https://wordpress.org/plugins/elasticpress/) plugin (version 5.0 or higher)
- [Posts to Posts](https://wordpress.org/plugins/posts-to-posts/) plugin (version 1.7 or higher)

## Installation

1. Download or clone this repository into your WordPress plugins directory
2. Activate the plugin through the WordPress admin panel
3. **Important:** After activation, you must update the Elasticsearch mapping and reindex all content:
   - Go to **ElasticPress** → **Sync** in your WordPress admin
   - Check **Delete all data and start fresh sync**
   - Click **Sync** to update the Elasticsearch mapping and reindex all existing content

ℹ️ **Alternatively** you can use [WP-CLI](https://www.elasticpress.io/resources/articles/what-is-the-elasticpress-sync/) to update Elasticsearch index :
   ```bash
   wp elasticpress sync --setup --yes
   ```

⚠️ **Warning:** Without updating the mapping and reindexing, P2P connections will not be indexed and queries will not work correctly.

## Usage

Once installed and configured, you can use standard Posts to Posts query variables in your `WP_Query` calls, and they will be automatically converted to Elasticsearch filters:

```php
$query = new WP_Query( array(
    'post_type'       => 'post',
    'connected_type' => 'posts_to_posts',
    'connected_items' => 123, // Post ID
) );
```

The plugin handles the conversion of these query variables to Elasticsearch filters automatically.

## Contributing

To set up the development environment:

1. Clone the repository:
   ```bash
   git clone https://github.com/petitphp/elasticpress-p2p.git
   cd elasticpress-p2p
   ```

2. Install dependencies:
   ```bash
   npm install
   composer install
   ```

3. Start the local development environment:
   ```bash
   npm run env:start
   ```
   
   This command will:
   - Start an Elasticsearch container (via Docker Compose)
   - Start a WordPress environment using `wp-env` with ElasticPress, Posts to Posts, and this plugin pre-installed

4. Access your local WordPress installation:
   - WordPress: http://localhost:8888
   - Elasticsearch: http://localhost:8890

5. After starting the environment, update the mapping and index content:
   ```bash
   npm run es:put-mapping
   npm run es:index
   ```

### Available Scripts

- `npm run env:start` - Start the Elasticsearch container and WordPress environment
- `npm run env:stop` - Stop the WordPress environment and Elasticsearch container
- `npm run env:reset` - Reset the WordPress environment (clean database)
- `npm run env:destroy` - Destroy the WordPress environment
- `npm run env:cli` - Run WP-CLI commands in the WordPress environment
- `npm run es:start` - Start only the Elasticsearch container
- `npm run es:stop` - Stop only the Elasticsearch container
- `npm run es:put-mapping` - Update Elasticsearch mapping
- `npm run es:index` - Reindex all content

### Code Quality

The project uses GrumPHP for code quality checks. Before committing, ensure your code passes:

```bash
composer run lint
```

To automatically fix code style issues:

```bash
composer run format
```

## License

This plugin is licensed under the GPL-2.0-or-later license.
