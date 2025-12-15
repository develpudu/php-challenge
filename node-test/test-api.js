#!/usr/bin/env node

const axios = require('axios');
const fs = require('fs');
const path = require('path');
const colors = require('colors');

class ApiTester {
    constructor() {
        this.baseURL = process.env.API_URL || 'http://localhost:8080';
        this.token = null;
        this.testData = null;
        this.results = {
            passed: 0,
            failed: 0,
            total: 0
        };
    }

    log(message, type = 'info') {
        const timestamp = new Date().toISOString();
        const prefix = `[${timestamp}]`;
        
        switch (type) {
            case 'success':
                console.log(`${prefix} ✅ ${message}`.green);
                break;
            case 'error':
                console.log(`${prefix} ❌ ${message}`.red);
                break;
            case 'warning':
                console.log(`${prefix} ⚠️  ${message}`.yellow);
                break;
            case 'info':
            default:
                console.log(`${prefix} ℹ️  ${message}`.blue);
                break;
        }
    }

    async loadTestData() {
        try {
            const dataPath = path.join(__dirname, 'test-data.json');
            const data = fs.readFileSync(dataPath, 'utf8');
            this.testData = JSON.parse(data);
            this.log(`Loaded test data with ${this.testData.orders.length} orders`, 'success');
        } catch (error) {
            this.log(`Failed to load test data: ${error.message}`, 'error');
            throw error;
        }
    }

    async authenticate() {
        try {
            this.log('Authenticating with API...');
            const response = await axios.post(`${this.baseURL}/auth/login`, {
                username: 'admin',
                password: 'password123'
            });

            if (response.data.success && response.data.data.token) {
                this.token = response.data.data.token;
                this.log('Authentication successful', 'success');
                return true;
            } else {
                throw new Error('Invalid response format');
            }
        } catch (error) {
            this.log(`Authentication failed: ${error.message}`, 'error');
            return false;
        }
    }

    async testHealthCheck() {
        try {
            this.log('Testing health check endpoint...');
            const response = await axios.get(`${this.baseURL}/health`);
            
            if (response.status === 200) {
                this.log('Health check passed', 'success');
                this.results.passed++;
            } else {
                throw new Error(`Unexpected status: ${response.status}`);
            }
        } catch (error) {
            this.log(`Health check failed: ${error.message}`, 'error');
            this.results.failed++;
        }
        this.results.total++;
    }

    async createOrder(orderData) {
        try {
            const response = await axios.post(`${this.baseURL}/orders`, orderData, {
                headers: {
                    'Authorization': `Bearer ${this.token}`,
                    'Content-Type': 'application/json'
                }
            });

            if (response.data.success && response.data.data.id) {
                this.log(`Order created successfully: ID ${response.data.data.id}`, 'success');
                this.results.passed++;
                return response.data.data.id;
            } else {
                throw new Error('Invalid response format');
            }
        } catch (error) {
            this.log(`Failed to create order: ${error.message}`, 'error');
            this.results.failed++;
            return null;
        }
    }

    async getOrder(orderId) {
        try {
            const response = await axios.get(`${this.baseURL}/orders/${orderId}`, {
                headers: {
                    'Authorization': `Bearer ${this.token}`
                }
            });

            if (response.data.success && response.data.data) {
                this.log(`Order retrieved successfully: ID ${orderId}`, 'success');
                this.results.passed++;
                return response.data.data;
            } else {
                throw new Error('Invalid response format');
            }
        } catch (error) {
            this.log(`Failed to get order ${orderId}: ${error.message}`, 'error');
            this.results.failed++;
            return null;
        }
    }

    async getAllOrders() {
        try {
            this.log('Retrieving all orders...');
            const response = await axios.get(`${this.baseURL}/orders`, {
                headers: {
                    'Authorization': `Bearer ${this.token}`
                }
            });

            if (response.data.success && response.data.data && Array.isArray(response.data.data.orders)) {
                this.log(`Retrieved ${response.data.data.orders.length} orders`, 'success');
                this.results.passed++;
                return response.data.data.orders;
            } else {
                throw new Error('Invalid response format');
            }
        } catch (error) {
            this.log(`Failed to get orders: ${error.message}`, 'error');
            this.results.failed++;
            return [];
        }
    }

    async updateOrderStatus(orderId, status) {
        try {
            const response = await axios.patch(`${this.baseURL}/orders/${orderId}/status`, 
                { status }, 
                {
                    headers: {
                        'Authorization': `Bearer ${this.token}`,
                        'Content-Type': 'application/json'
                    }
                }
            );

            if (response.data.success) {
                this.log(`Order ${orderId} status updated to ${status}`, 'success');
                this.results.passed++;
                return true;
            } else {
                throw new Error('Invalid response format');
            }
        } catch (error) {
            this.log(`Failed to update order ${orderId} status: ${error.message}`, 'error');
            this.results.failed++;
            return false;
        }
    }

    async runOrderTests() {
        this.log('Starting order tests...', 'info');
        const createdOrderIds = [];

        // Create orders from test data
        for (const orderData of this.testData.orders) {
            this.results.total++;
            const orderId = await this.createOrder(orderData);
            if (orderId) {
                createdOrderIds.push(orderId);
            }
        }

        // Test retrieving orders
        this.results.total++;
        await this.getAllOrders();

        // Test individual order retrieval and status updates
        for (const orderId of createdOrderIds) {
            this.results.total++;
            await this.getOrder(orderId);

            // Test status update
            this.results.total++;
            await this.updateOrderStatus(orderId, 'processing');
        }

        this.log(`Order tests completed. Created ${createdOrderIds.length} orders`, 'info');
    }

    async runAuthTests() {
        this.log('Starting authentication tests...', 'info');
        
        // Test invalid credentials
        this.results.total++;
        try {
            await axios.post(`${this.baseURL}/auth/login`, {
                username: 'invalid',
                password: 'invalid'
            });
            this.log('Invalid credentials test failed - should have been rejected', 'error');
            this.results.failed++;
        } catch (error) {
            if (error.response && error.response.status === 401) {
                this.log('Invalid credentials correctly rejected', 'success');
                this.results.passed++;
            } else {
                this.log(`Unexpected error in auth test: ${error.message}`, 'error');
                this.results.failed++;
            }
        }
    }

    printResults() {
        console.log('\n' + '='.repeat(50).cyan);
        console.log('TEST RESULTS'.cyan.bold);
        console.log('='.repeat(50).cyan);
        console.log(`Total Tests: ${this.results.total}`.white);
        console.log(`Passed: ${this.results.passed}`.green);
        console.log(`Failed: ${this.results.failed}`.red);
        console.log(`Success Rate: ${((this.results.passed / this.results.total) * 100).toFixed(1)}%`.yellow);
        console.log('='.repeat(50).cyan);

        if (this.results.failed > 0) {
            process.exit(1);
        }
    }

    async run() {
        const args = process.argv.slice(2);
        const authOnly = args.includes('--auth-only');
        const ordersOnly = args.includes('--orders-only');

        try {
            this.log('Starting API tests...', 'info');
            this.log(`Base URL: ${this.baseURL}`, 'info');

            // Load test data
            await this.loadTestData();

            // Health check
            await this.testHealthCheck();

            // Authentication (setup step)
            if (!await this.authenticate()) {
                throw new Error('Authentication failed');
            }

            if (authOnly) {
                await this.runAuthTests();
            } else if (ordersOnly) {
                await this.runOrderTests();
            } else {
                await this.runAuthTests();
                await this.runOrderTests();
            }

            this.printResults();

        } catch (error) {
            this.log(`Test execution failed: ${error.message}`, 'error');
            process.exit(1);
        }
    }
}

// Run tests if called directly
if (require.main === module) {
    const tester = new ApiTester();
    tester.run();
}

module.exports = ApiTester;