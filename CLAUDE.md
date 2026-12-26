# CLAUDE.md - Project Instructions for wrklst-plugin

This is a WordPress plugin project for Wrklst.

## Project Overview
- Plugin Name: Wrklst Plugin
- Type: WordPress Plugin
- Repository: git@github.com:wrklst/wrklst-plugin.git

## Development Guidelines
- Follow WordPress coding standards
- Ensure compatibility with latest WordPress version
- Test changes before committing

## Key Files and Directories
- Main plugin file location: wp-content/plugins/wrklst-plugin/
- Follow existing code patterns and conventions in the codebase

## Testing
- Test plugin activation/deactivation
- Verify functionality in WordPress admin and frontend
- Check for PHP errors and warnings

## Git Workflow
- Current branch: master
- Main branch for PRs: master
- Always pull latest changes before starting new work
## Use Graphify before grep

This repository is indexed by Graphify: a code graph over its call, dependency, and test structure, exposed through a connected Graphify MCP server. Before reaching for grep or reading files, use the Graphify tools your MCP client lists (their exact names and descriptions are in the server's tool list) for what the graph knows and a text search does not:

- find where a symbol, function, or class is defined (instead of grepping for it)
- understand how something works, or where a behavior is handled
- find who calls a function, or what it calls
- see what a change affects (its blast radius) and which tests cover it
- map a file's dependencies and dependents

Fall back to grep or file reads only for what the graph does not model: literal string or comment matches, non-indexed files, or reading a file you have already located. If no Graphify tools are listed, check the MCP server connection.
